<?php

namespace App\Services;

use App\Jobs\ProfilePipeline\SigningActorDiscoveryPipeline;
use App\Models\Profile;
use App\Services\Federation\FederationPolicy;
use App\Services\Federation\FetchQuota;
use App\Util\ActivityPub\Helpers;
use App\Util\ActivityPub\HttpSignature;
use App\Util\ActivityPub\Signatures\Rfc9421;
use App\Util\ActivityPub\Signatures\SignatureFormat;
use App\Util\ActivityPub\Signatures\SignatureNegotiator;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Verifies draft-cavage HTTP signatures on incoming GET requests.
 *
 * No remote request is ever made while verifying: a signer we have not seen
 * before is discovered in the background and verified on its next attempt.
 */
class ActivityPubSignedFetchService
{
    const DISCOVERY_KEY = 'pf:services:ap-signed-fetch:discover:';

    const DISCOVERY_TTL = 600;

    public const SIGNER_ATTRIBUTE = 'pf.activitypub.signer';

    public const INLINE_HOURLY = 30;

    public const INLINE_DAILY = 200;

    private const INLINE_QUOTA_KEY = 'pf:services:ap-signed-fetch:inline:';

    /**
     * Without these in the signed set a signature could be replayed against
     * another path or host.
     */
    private const REQUIRED_SIGNED_HEADERS = [
        '(request-target)',
        'host',
        'date',
    ];

    private const SUPPORTED_ALGORITHMS = [
        'rsa-sha256',
        'hs2019',
    ];

    /**
     * Return the remote profile that signed the request, or null when the
     * request is unsigned, invalid, or signed by an actor we cannot verify
     * yet.
     */
    public static function verify(Request $request, bool $discoverInline = false): ?Profile
    {
        if ($request->attributes->has(self::SIGNER_ATTRIBUTE)) {
            return $request->attributes->get(self::SIGNER_ATTRIBUTE);
        }

        $signer = self::resolve($request, $discoverInline);
        $request->attributes->set(self::SIGNER_ATTRIBUTE, $signer);

        return $signer;
    }

    public static function signed(Request $request): bool
    {
        return $request->headers->has('signature') || $request->headers->has('signature-input');
    }

    protected static function resolve(Request $request, bool $discoverInline): ?Profile
    {
        $headers = $request->headers->all();
        $signature = HttpSignature::inspect($headers);

        if ($signature === null) {
            return null;
        }

        if ($signature->format === SignatureFormat::Cavage) {
            if (
                $signature->algorithm !== null
                && ! in_array($signature->algorithm, self::SUPPORTED_ALGORITHMS, true)
            ) {
                return null;
            }

            if (! $signature->coversAll(self::REQUIRED_SIGNED_HEADERS)) {
                return null;
            }

            if (! self::hasFreshDate($request->header('Date'))) {
                return null;
            }
        } elseif (! Rfc9421::coversTarget($signature)) {
            return null;
        }

        $keyId = Helpers::validateUrl($signature->keyId);

        if (! $keyId) {
            return null;
        }

        $keyHost = strtolower((string) parse_url($keyId, PHP_URL_HOST));

        if (
            $keyHost === ''
            || Helpers::isLocalDomain($keyHost)
            || ! FederationPolicy::allows($keyHost)
        ) {
            return null;
        }

        $signer = ActorKeyService::profileForKeyId($keyId, true);

        if (! $signer && $discoverInline) {
            $signer = self::discoverNow($keyId);
        }

        if (! $signer) {
            self::discover($keyId);

            return null;
        }

        if ($signer->status !== null || empty($signer->public_key)) {
            return null;
        }

        // Rebind: the profile bound to this keyId must live on the keyId host.
        if (strtolower((string) parse_url((string) $signer->remote_url, PHP_URL_HOST)) !== $keyHost) {
            return null;
        }

        $key = ActorKeyService::verificationKey($signer, $keyId);

        if (! $key) {
            return null;
        }

        $verified = HttpSignature::verifyRequest(
            $key,
            $signature,
            $headers,
            'get',
            $request->getRequestUri(),
            null,
            [
                'max_age' => 43200,
                'require_digest' => false,
            ]
        );

        if (! $verified) {
            // The signer may have rotated its key since we last fetched it.
            if (Helpers::needsFetch($signer)) {
                self::discover($keyId);
            }

            return null;
        }

        SignatureNegotiator::observeInbound($keyId, $signature->format);

        return $signer;
    }

    protected static function discoverNow(string $keyId): ?Profile
    {
        $key = self::DISCOVERY_KEY.hash('sha256', $keyId);
        $host = strtolower((string) parse_url($keyId, PHP_URL_HOST));

        if (Cache::has($key) || FetchQuota::take(self::INLINE_QUOTA_KEY.$host, self::INLINE_HOURLY, self::INLINE_DAILY) !== null) {
            return null;
        }

        if (! Cache::add($key, 1, self::DISCOVERY_TTL)) {
            return null;
        }

        try {
            (new SigningActorDiscoveryPipeline($keyId))->handle();
        } catch (Throwable) {
            return null;
        }

        return ActorKeyService::profileForKeyId($keyId, true);
    }

    protected static function discover(string $keyId): void
    {
        if (! Cache::add(self::DISCOVERY_KEY.hash('sha256', $keyId), 1, self::DISCOVERY_TTL)) {
            return;
        }

        SigningActorDiscoveryPipeline::dispatch($keyId)->onQueue('low');
    }

    /**
     * Not older than 12 hours and not more than an hour in the future.
     */
    protected static function hasFreshDate(mixed $date): bool
    {
        if (! is_string($date) || trim($date) === '') {
            return false;
        }

        try {
            $parsed = Carbon::parse($date);
        } catch (Throwable) {
            return false;
        }

        return $parsed->gt(now()->subHours(12))
            && $parsed->lt(now()->addHour());
    }
}
