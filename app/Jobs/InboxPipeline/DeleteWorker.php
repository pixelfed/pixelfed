<?php

namespace App\Jobs\InboxPipeline;

use App\Federation\Handlers\GroupRemoteHandler;
use App\Federation\Handlers\VideoThreadHandler;
use App\Jobs\DeletePipeline\DeleteRemoteProfilePipeline;
use App\Jobs\InboxPipeline\Concerns\MatchesActorUrl;
use App\Models\Profile;
use App\Services\ActorKeyService;
use App\Util\ActivityPub\Helpers;
use App\Util\ActivityPub\HttpSignature;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class DeleteWorker implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, MatchesActorUrl, Queueable, SerializesModels;

    protected $headers;

    protected $payload;

    protected $inboxPath = '/f/inbox';

    public $timeout = 300;

    public $tries = 1;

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
        $payload = $this->payload;

        // Verify headers exist
        if (! $headers) {
            Log::info('DeleteWorker: Headers not provided, skipping job');

            return;
        }

        // Verify payload exists
        if (! $payload) {
            Log::info('DeleteWorker: Payload not provided, skipping job');

            return;
        }

        $payload = json_decode($payload, true, 8);

        if (! is_array($headers) || ! HttpSignature::present($headers)) {
            Log::info('DeleteWorker: Missing signature in headers, skipping job');

            return;
        }

        if (! $headers || ! $payload) {
            Log::info('DeleteWorker: Empty headers or payload, skipping job');

            return;
        }

        if (
            $payload['type'] === 'Delete' &&
            ((is_string($payload['object']) &&
                $payload['object'] === $payload['actor']) ||
                (is_array($payload['object']) &&
                    isset($payload['object']['id'], $payload['object']['type']) &&
                    in_array($payload['object']['type'], ['Person', 'Group'], true) &&
                    $payload['actor'] === $payload['object']['id']
                ))
        ) {
            $actor = $payload['actor'];
            if ($this->verifySignature($headers, $payload) == true) {
                GroupRemoteHandler::actorDeleted((string) $actor);
                $actorDelete = Profile::whereRemoteUrl($actor)->exists();
                if ($actorDelete) {
                    if ($this->verifySignature($headers, $payload) == true) {
                        $profile = Profile::whereNotNull('domain')
                            ->whereNull('status')
                            ->whereRemoteUrl($actor)
                            ->first();
                        if ($profile) {
                            DeleteRemoteProfilePipeline::dispatch($profile)->onQueue('inbox');
                        }

                        return;
                    }

                    // Signature verification failed, exit.
                    return;
                }

                // Remote user doesn't exist, exit early.
                return;
            }

            return;
        }
        $profile = null;
        if ($this->verifySignature($headers, $payload) == true) {
            ActivityHandler::dispatch($headers, $profile, $payload)->onQueue('delete');

            return;
        }

        VideoThreadHandler::forwarded($headers, $payload, $this->payload, $this->inboxPath);
    }

    protected function verifySignature($headers, $payload)
    {
        $body = $this->payload;
        $bodyDecoded = $payload;
        if (! is_array($headers) || ! HttpSignature::present($headers)) {
            return false;
        }
        $signature = HttpSignature::inspect($headers);
        if (! $signature) {
            return false;
        }
        if (! HttpSignature::isFresh($signature, $headers, 86400)) {
            return false;
        }
        if (! isset($bodyDecoded['id'], $bodyDecoded['actor'])) {
            return false;
        }

        $keyId = Helpers::validateUrl($signature->keyId);
        $id = Helpers::validateUrl($bodyDecoded['id']);
        $claimedActor = self::actorUrl($bodyDecoded['actor']);
        $claimedActor = $claimedActor ? Helpers::validateUrl($claimedActor) : null;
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
        ) {
            return false;
        }
        $signer = ActorKeyService::profileForKeyId($keyId);
        if (! $signer) {
            $signer = Helpers::profileFirstOrNew($claimedActor);
        }
        if (! $signer) {
            return false;
        }
        if (! self::sameActorUrl($signer->remote_url, $claimedActor)) {
            return false;
        }
        $key = ActorKeyService::verificationKey($signer, $keyId);
        if (! $key) {
            return false;
        }

        return HttpSignature::verifyRequest($key, $signature, $headers, 'post', $this->inboxPath, $body, [
            'max_age' => 86400,
            'skew' => 86400,
            'check_expires' => false,
        ]);
    }
}
