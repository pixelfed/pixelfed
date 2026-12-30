<?php

namespace App\Jobs\InboxPipeline;

use App\Federation\Handlers\VideoThreadHandler;
use App\Jobs\InboxPipeline\Concerns\MatchesActorUrl;
use App\Jobs\InboxPipeline\Concerns\RejectsReplays;
use App\Jobs\InboxPipeline\Concerns\RetriesWhenActorUnavailable;
use App\Services\ActorKeyService;
use App\Services\BlockSyncService;
use App\Services\DeliveryHostService;
use App\Services\Federation\FederationPolicy;
use App\Services\FollowersSyncService;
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

class InboxWorker implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;
    use MatchesActorUrl;
    use RejectsReplays;
    use RetriesWhenActorUnavailable;

    protected const int SIGNATURE_MAX_AGE = 86400;

    protected $headers;

    protected $payload;

    protected string $inboxPath = '/f/inbox';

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
    public function __construct($headers, $payload, ?string $inboxPath = null)
    {
        $this->headers = $headers;
        $this->payload = $payload;

        if ($inboxPath) {
            $this->inboxPath = $inboxPath;
        }
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $profile = null;
        $headers = $this->headers;

        if (empty($headers) || empty($this->payload) || ! HttpSignature::present($headers)) {
            return;
        }

        $payload = json_decode($this->payload, true, 8);

        if ($this->verifySignature($headers, $payload) == true) {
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

            ActivityHandler::dispatch($headers, $profile, $payload)->onQueue('shared');

            return;
        }

        if (VideoThreadHandler::forwarded($headers, $payload, $this->payload, $this->inboxPath)) {
            return;
        }

        $this->retryLaterIfActorUnavailable();
    }

    protected function verifySignature($headers, $payload)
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
        if (! isset($bodyDecoded['id']) || ! isset($bodyDecoded['actor'])) {
            return false;
        }

        $keyId = Helpers::validateUrl($signature->keyId);

        $claimedActor = self::actorUrl($bodyDecoded['actor'] ?? null);
        if (! $claimedActor && $keyId && InboxValidator::actorOptionalFor($bodyDecoded)) {
            $claimedActor = strtok($keyId, '#');
        }
        if (! $claimedActor) {
            return false;
        }

        $id = Helpers::validateUrl($bodyDecoded['id']);
        $claimedActor = Helpers::validateUrl($claimedActor);
        if (! $keyId || ! $id || ! $claimedActor) {
            return false;
        }

        $keyDomain = parse_url($keyId, PHP_URL_HOST);
        $idDomain = parse_url($id, PHP_URL_HOST);
        $actorDomain = parse_url($claimedActor, PHP_URL_HOST);
        if (
            isset($bodyDecoded['object'])
            && is_array($bodyDecoded['object'])
            && isset($bodyDecoded['object']['attributedTo'])
            && ! InboxValidator::relaysGatedComment($bodyDecoded)
        ) {
            $attr = self::actorUrl($bodyDecoded['object']['attributedTo']);
            if (! $attr || parse_url($attr, PHP_URL_HOST) !== $keyDomain) {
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

        // Resolve the profile that owns the signing key.
        $signer = ActorKeyService::profileForKeyId($keyId);
        if (! $signer) {
            $signer = Helpers::profileFirstOrNew($claimedActor);
        }
        if (! $signer) {
            $this->markActorUnavailable($claimedActor);

            return false;
        }

        // The key owner MUST be the actor the activity claims to be from.
        // A same-host check is not enough: every account on a multi-user
        // instance shares $keyDomain. This subsumes the old rebind check,
        // since a row whose remote_url is on another host can never equal
        // $claimedActor.
        if (! self::sameActorUrl($signer->remote_url, $claimedActor)) {
            return false;
        }

        $key = ActorKeyService::verificationKey($signer, $keyId);
        if (! $key) {
            return false;
        }
        $verified = HttpSignature::verifyRequest($key, $signature, $headers, 'post', $this->inboxPath, $body, [
            'max_age' => self::SIGNATURE_MAX_AGE,
            'skew' => self::SIGNATURE_MAX_AGE,
            'check_expires' => false,
        ]);

        if ($verified) {
            SignatureNegotiator::observeInbound($keyId, $signature->format);
        }

        return $verified;
    }
}
