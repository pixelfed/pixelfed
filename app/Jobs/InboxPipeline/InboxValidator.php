<?php

namespace App\Jobs\InboxPipeline;

use App\Jobs\InboxPipeline\Concerns\MatchesActorUrl;
use App\Jobs\InboxPipeline\Concerns\RejectsReplays;
use App\Jobs\InboxPipeline\Concerns\RetriesWhenActorUnavailable;
use App\Models\Profile;
use App\Services\ActorKeyService;
use App\Services\BlockSyncService;
use App\Services\DeliveryHostService;
use App\Services\Federation\FederationPolicy;
use App\Services\FollowersSyncService;
use App\Services\GatedConversationService;
use App\Services\InstanceService;
use App\Util\ActivityPub\Helpers;
use App\Util\ActivityPub\HttpSignature;
use App\Util\ActivityPub\Signatures\SignatureNegotiator;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Lottery;

class InboxValidator implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;
    use MatchesActorUrl;
    use RejectsReplays;
    use RetriesWhenActorUnavailable;

    protected const int SIGNATURE_MAX_AGE = 86400;

    protected $username;

    protected $headers;

    protected $payload;

    public $timeout = 300;

    // One attempt plus the retries in RetriesWhenActorUnavailable. Exceptions
    // still fail the job immediately because of $maxExceptions below.
    public $tries = 4;

    public $maxExceptions = 1;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($username, $headers, $payload)
    {
        $this->username = $username;
        $this->headers = $headers;
        $this->payload = $payload;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $username = $this->username;
        $headers = $this->headers;

        if (empty($headers) || empty($this->payload) || ! HttpSignature::present($headers)) {
            return;
        }

        $payload = json_decode($this->payload, true, 8);

        $profile = Profile::whereNull('domain')->whereUsername($username)->first();

        if (empty($profile) || empty($headers) || empty($payload)) {
            return;
        }

        if ($profile->status != null) {
            return;
        }

        if ($this->verifySignature($headers, $profile, $payload) == true) {
            if (self::isReplay($headers, $this->payload)) {
                return;
            }

            if (isset($payload['id'])) {
                $lockKey = 'pf:ap:user-inbox:activity:'.hash('sha256', $payload['id']);
                if (! Cache::add($lockKey, 1, 3600)) {
                    // Already processed after valid signature check
                    return;
                }
            }

            // FEP-8fcf: compare the sender's followers digest with our copy
            FollowersSyncService::handleInboundHeaders($headers);

            // FEP-070c: compare the sender's block digest with our copy
            BlockSyncService::handleInboundHeaders($headers);

            DeliveryHostService::recordInbound($payload['actor'] ?? null);

            InstanceService::seen($payload['actor'] ?? null);

            if (isset($payload['type']) && in_array($payload['type'], ['Follow', 'Accept'])) {
                ActivityHandler::dispatch($headers, $profile, $payload)->onQueue('follow');
            } else {
                $onQueue = Lottery::odds(1, 12)->winner(fn (): string => 'high')->loser(fn (): string => 'inbox')->choose();
                ActivityHandler::dispatch($headers, $profile, $payload)->onQueue($onQueue);
            }

            return;
        }

        $this->retryLaterIfActorUnavailable();
    }

    protected function verifySignature($headers, $profile, $payload)
    {
        $body = $this->payload;
        $bodyDecoded = $payload;
        $signature = HttpSignature::inspect($headers);
        if (! $signature) {
            return false;
        }
        if (! HttpSignature::isFresh($signature, $headers, self::SIGNATURE_MAX_AGE)) {
            return false;
        }
        if (! isset($bodyDecoded['id'])) {
            return false;
        }

        $keyId = Helpers::validateUrl($signature->keyId);
        $id = Helpers::validateUrl($bodyDecoded['id']);
        $keyDomain = parse_url($keyId, PHP_URL_HOST);
        $idDomain = parse_url($id, PHP_URL_HOST);
        $claimedActor = Helpers::pluckval($bodyDecoded['actor'] ?? null);
        if (is_array($claimedActor)) {
            $claimedActor = $claimedActor['id'] ?? null;
        }
        if (! $claimedActor && self::actorOptionalFor($bodyDecoded)) {
            $claimedActor = $keyId ? strtok($keyId, '#') : null;
        }
        $actorDomain = parse_url((string) $claimedActor, PHP_URL_HOST);
        if (
            isset($bodyDecoded['object'])
            && is_array($bodyDecoded['object'])
            && isset($bodyDecoded['object']['attributedTo'])
            && ! self::relaysGatedComment($bodyDecoded)
        ) {
            $attr = Helpers::pluckval($bodyDecoded['object']['attributedTo']);
            if (is_array($attr)) {
                if (isset($attr['id'])) {
                    $attr = $attr['id'];
                } else {
                    $attr = '';
                }
            }
            if (parse_url($attr, PHP_URL_HOST) !== $keyDomain) {
                return false;
            }
        }
        if (
            ! $keyDomain || ! $idDomain || ! $actorDomain
            || $keyDomain !== $idDomain || $keyDomain !== $actorDomain
            || Helpers::isLocalDomain($keyDomain)
            || ! FederationPolicy::allows($keyDomain)
        ) {
            return false;
        }
        $actor = ActorKeyService::profileForKeyId($keyId);
        if (! $actor) {
            $actor = Helpers::profileFirstOrNew($claimedActor);
        }
        if (! $actor) {
            $this->markActorUnavailable($claimedActor);

            return false;
        }
        // The key owner MUST be the actor the activity claims to be from.
        // A same-host check is not enough: every account on a multi-user
        // instance shares $keyDomain, so one account could sign on behalf of
        // another on the same host. An exact actor-URL match closes that gap.
        if (! self::sameActorUrl($actor->remote_url, $claimedActor)) {
            return false;
        }
        $key = ActorKeyService::verificationKey($actor, $keyId);
        if (! $key) {
            return false;
        }
        $inboxPath = "/users/{$profile->username}/inbox";
        $verified = HttpSignature::verifyRequest($key, $signature, $headers, 'post', $inboxPath, $body, [
            'max_age' => self::SIGNATURE_MAX_AGE,
            'skew' => self::SIGNATURE_MAX_AGE,
            'check_expires' => false,
        ]);

        if ($verified) {
            SignatureNegotiator::observeInbound($keyId, $signature->format);
        }

        return $verified;
    }

    public static function relaysGatedComment(array $payload): bool
    {
        return ($payload['type'] ?? null) === 'Add'
            && is_array($payload['object'] ?? null)
            && ($payload['object']['type'] ?? null) === GatedConversationService::OBJECT_TYPE;
    }

    public static function actorOptionalFor(array $payload): bool
    {
        return isset($payload['type']) && $payload['type'] === 'FeatureRequest';
    }
}
