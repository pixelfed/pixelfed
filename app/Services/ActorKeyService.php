<?php

namespace App\Services;

use App\Jobs\ProfilePipeline\SigningActorDiscoveryPipeline;
use App\Models\ActorKey;
use App\Models\Group;
use App\Models\InstanceActor;
use App\Models\Profile;
use App\Util\ActivityPub\HttpSignature;
use App\Util\ActivityPub\Signatures\KeyGenerator;
use App\Util\ActivityPub\Signatures\KeyMaterial;
use App\Util\ActivityPub\Signatures\SignatureAlgorithm;
use App\Util\ActivityPub\Signatures\SignatureFormat;
use App\Util\ActivityPub\Signatures\SignatureNegotiator;
use App\Util\ActivityPub\Signatures\SigningKey;
use App\Util\ActivityPub\Signatures\VerificationKey;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

class ActorKeyService
{
    const LOCAL_CACHE_KEY = 'pf:services:actor-keys:local:';

    const GROUP_CACHE_KEY = 'pf:services:actor-keys:group:';

    const INSTANCE_CACHE_KEY = 'pf:services:actor-keys:instance';

    const GENERATION_BACKOFF_KEY = 'pf:services:actor-keys:generation-failed:';

    const DISCOVERY_KEY = 'pf:services:actor-keys:discover:';

    const MULTIKEY_CONTEXT = 'https://w3id.org/security/multikey/v1';

    const MAX_REMOTE_KEYS = 8;

    public static function signingKey(Profile|Group $profile, SignatureFormat $format, ?SignatureAlgorithm $algorithm = null): ?SigningKey
    {
        if (self::isRemote($profile) || empty($profile->private_key)) {
            return null;
        }

        $main = new SigningKey((string) $profile->keyId(), (string) $profile->private_key);

        if ($format === SignatureFormat::Cavage) {
            return $main;
        }

        $algorithm ??= SignatureNegotiator::algorithm();

        if (! $algorithm->isSupported()) {
            return $main;
        }

        if ($algorithm->usesMainKey()) {
            return new SigningKey($main->keyId, $main->privateKey, $algorithm);
        }

        $key = self::localKey($profile, $algorithm) ?? self::generateOnDemand($profile, $algorithm);

        return $key?->signingKey() ?? $main;
    }

    public static function instanceSigningKey(SignatureFormat $format, ?SignatureAlgorithm $algorithm = null): SigningKey
    {
        $main = new SigningKey(HttpSignature::instanceActorKeyId(), HttpSignature::instanceActorPrivateKey());

        if ($format === SignatureFormat::Cavage) {
            return $main;
        }

        $algorithm ??= SignatureNegotiator::algorithm();

        if (! $algorithm->isSupported()) {
            return $main;
        }

        if ($algorithm->usesMainKey()) {
            return new SigningKey($main->keyId, $main->privateKey, $algorithm);
        }

        $key = self::localKey(null, $algorithm) ?? self::generateOnDemand(null, $algorithm);

        return $key?->signingKey() ?? $main;
    }

    public static function localKey(Profile|Group|null $profile, SignatureAlgorithm $algorithm): ?ActorKey
    {
        return self::ownerQuery($profile)
            ->where('algorithm', $algorithm->value)
            ->whereNotNull('private_key')
            ->whereNull('revoked_at')
            ->latest('id')
            ->first();
    }

    public static function generate(Profile|Group|null $profile, SignatureAlgorithm $algorithm, bool $rotate = false): ActorKey
    {
        if ($profile !== null && (self::isRemote($profile) || empty($profile->private_key))) {
            throw new InvalidArgumentException('Signing keys can only be generated for local accounts.');
        }

        $existing = self::localKey($profile, $algorithm);

        if ($existing && ! $rotate) {
            return $existing;
        }

        $pair = KeyGenerator::generate($algorithm);
        $fragment = '#'.$algorithm->keyFragment();

        if ($existing || self::ownerQuery($profile)->where('algorithm', $algorithm->value)->exists()) {
            $fragment .= '-'.Str::lower(Str::random(8));
        }

        $controller = self::controllerId($profile);

        $key = ActorKey::create([
            'profile_id' => $profile instanceof Profile ? $profile->id : null,
            'group_id' => $profile instanceof Group ? $profile->id : null,
            'instance_actor' => $profile === null,
            'key_id' => $controller.$fragment,
            'algorithm' => $algorithm->value,
            'public_key' => $pair['public'],
            'public_key_multibase' => KeyMaterial::toMultibase($pair['public']),
            'private_key' => $pair['private'],
        ]);

        if ($existing) {
            $existing->delete();
        }

        self::flushLocal($profile);

        return $key;
    }

    public static function revoke(Profile|Group|null $profile, ?SignatureAlgorithm $algorithm = null): int
    {
        $query = self::ownerQuery($profile)->whereNotNull('private_key');

        if ($algorithm) {
            $query->where('algorithm', $algorithm->value);
        }

        $count = $query->delete();
        self::flushLocal($profile);

        return (int) $count;
    }

    public static function publishedKeys(Profile|Group|null $profile): array
    {
        $key = self::cacheKey($profile);

        return Cache::remember($key, 86400, function () use ($profile) {
            return self::ownerQuery($profile)
                ->whereNotNull('private_key')
                ->whereNull('revoked_at')
                ->orderBy('id')
                ->get()
                ->map(fn (ActorKey $key) => [
                    'id' => $key->key_id,
                    'algorithm' => $key->algorithm,
                    'publicKeyMultibase' => KeyMaterial::toMultibase((string) $key->public_key),
                ])
                ->filter(fn (array $key) => is_string($key['publicKeyMultibase']) && $key['publicKeyMultibase'] !== '')
                ->values()
                ->all();
        });
    }

    public static function decorateActor(array $actor, Profile|Group|null $profile): array
    {
        try {
            $keys = self::publishedKeys($profile);
        } catch (Throwable) {
            return $actor;
        }

        if ($keys === [] || ! isset($actor['id'])) {
            return $actor;
        }

        $actor['assertionMethod'] = array_map(fn (array $key) => [
            'id' => $key['id'],
            'type' => 'Multikey',
            'controller' => $actor['id'],
            'publicKeyMultibase' => $key['publicKeyMultibase'],
        ], $keys);

        $context = $actor['@context'] ?? [];
        $context = is_array($context) ? $context : [$context];
        $terms = [];

        if ($context !== [] && is_array(end($context))) {
            $terms = array_pop($context);
        }

        if (! in_array(self::MULTIKEY_CONTEXT, $context, true)) {
            $context[] = self::MULTIKEY_CONTEXT;
        }

        $terms['assertionMethod'] = [
            '@id' => 'https://w3id.org/security#assertionMethod',
            '@type' => '@id',
            '@container' => '@set',
        ];

        $context[] = $terms;
        $actor['@context'] = $context;

        return $actor;
    }

    public static function profileForKeyId(?string $keyId, bool $remoteOnly = false): ?Profile
    {
        if (! is_string($keyId) || $keyId === '') {
            return null;
        }

        $query = Profile::where('key_id', $keyId);

        if ($remoteOnly) {
            $query->whereNotNull('domain');
        }

        $profile = $query->first();

        if ($profile) {
            return $profile;
        }

        $actorKey = ActorKey::where('key_id', $keyId)
            ->whereNotNull('profile_id')
            ->whereNull('revoked_at')
            ->first();

        if (! $actorKey) {
            return self::profileForActorUrl($keyId);
        }

        $profile = Profile::find($actorKey->profile_id);

        if (! $profile || ($remoteOnly && $profile->domain === null)) {
            return null;
        }

        return $profile;
    }

    private static function profileForActorUrl(string $url): ?Profile
    {
        if (str_contains($url, '#')) {
            return null;
        }

        $profile = Profile::where('remote_url', $url)->whereNotNull('domain')->first();

        return $profile && $profile->remote_url === $url ? $profile : null;
    }

    public static function verificationKey(Profile $profile, string $keyId): ?VerificationKey
    {
        if ($keyId === '') {
            return null;
        }

        $actorKey = ActorKey::where('key_id', $keyId)
            ->where('profile_id', $profile->id)
            ->whereNull('revoked_at')
            ->first();

        if ($actorKey) {
            return $actorKey->verificationKey();
        }

        if (empty($profile->public_key)) {
            return null;
        }

        if ($profile->domain !== null && $keyId !== $profile->key_id && $keyId !== $profile->remote_url) {
            self::discoverKey($keyId);
        }

        return new VerificationKey($keyId, (string) $profile->public_key);
    }

    public static function discoverKey(string $keyId): void
    {
        try {
            if (Cache::add(self::DISCOVERY_KEY.hash('sha256', $keyId), 1, 600)) {
                SigningActorDiscoveryPipeline::dispatch($keyId)->onQueue('low');
            }
        } catch (Throwable) {
        }
    }

    public static function syncRemote(Profile $profile, array $actor): void
    {
        if ($profile->domain === null || ! empty($profile->private_key) || ! is_string($actor['id'] ?? null)) {
            return;
        }

        try {
            self::storeRemote($profile, $actor);
        } catch (Throwable $e) {
            Log::debug('ActorKeyService: unable to sync remote keys', [
                'profile_id' => $profile->id,
                'exception' => $e::class,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public static function remoteMultikeys(array $actor): array
    {
        $actorId = $actor['id'] ?? null;
        $methods = $actor['assertionMethod'] ?? [];

        if (! is_string($actorId) || $actorId === '') {
            return [];
        }

        if (! is_array($methods) || ! array_is_list($methods)) {
            $methods = [$methods];
        }

        $keys = [];

        foreach ($methods as $method) {
            if (count($keys) >= self::MAX_REMOTE_KEYS) {
                break;
            }

            if (! is_array($method)) {
                continue;
            }

            $type = $method['type'] ?? null;
            $types = is_array($type) ? $type : [$type];

            if (! in_array('Multikey', $types, true)) {
                continue;
            }

            $id = $method['id'] ?? null;
            $controller = $method['controller'] ?? null;

            if (! is_string($id) || ! is_string($controller) || $controller !== $actorId) {
                continue;
            }

            if (strlen($id) > 255 || ! str_contains($id, '#') || explode('#', $id, 2)[0] !== $actorId) {
                continue;
            }

            $decoded = KeyMaterial::fromMultibase($method['publicKeyMultibase'] ?? null);

            if ($decoded === null) {
                continue;
            }

            [$keyType, $pem] = $decoded;

            $keys[$id] = [
                'key_id' => $id,
                'algorithm' => SignatureAlgorithm::defaultFor($keyType)->value,
                'public_key' => $pem,
                'public_key_multibase' => $method['publicKeyMultibase'],
            ];
        }

        return array_values($keys);
    }

    public static function forgetRemote(int $profileId): void
    {
        ActorKey::where('profile_id', $profileId)->whereNull('private_key')->delete();
    }

    public static function flushLocal(Profile|Group|null $profile): void
    {
        if ($profile === null) {
            Cache::forget(self::INSTANCE_CACHE_KEY);
            Cache::forget(InstanceActor::PROFILE_KEY);

            return;
        }

        if ($profile instanceof Group) {
            Cache::forget(self::GROUP_CACHE_KEY.$profile->id);

            return;
        }

        Cache::forget(self::LOCAL_CACHE_KEY.$profile->id);
        Cache::forget('pf:activitypub:user-object:by-id:'.$profile->id);
    }

    protected static function storeRemote(Profile $profile, array $actor): void
    {
        $keys = array_filter(
            self::remoteMultikeys($actor),
            fn (array $key) => $key['key_id'] !== $profile->key_id
        );

        $keep = [];

        foreach ($keys as $key) {
            $existing = ActorKey::where('key_id', $key['key_id'])->first();

            if ($existing && ((int) $existing->profile_id !== (int) $profile->id || $existing->private_key !== null)) {
                continue;
            }

            try {
                if ($existing) {
                    $existing->fill([
                        'algorithm' => $key['algorithm'],
                        'public_key' => $key['public_key'],
                        'public_key_multibase' => $key['public_key_multibase'],
                        'revoked_at' => null,
                    ]);

                    if ($existing->isDirty()) {
                        $existing->save();
                    }
                } else {
                    ActorKey::create($key + [
                        'profile_id' => $profile->id,
                        'instance_actor' => false,
                    ]);
                }
            } catch (QueryException) {
                continue;
            }

            $keep[] = $key['key_id'];
        }

        ActorKey::where('profile_id', $profile->id)
            ->whereNull('private_key')
            ->when($keep !== [], fn ($query) => $query->whereNotIn('key_id', $keep))
            ->delete();
    }

    protected static function generateOnDemand(Profile|Group|null $profile, SignatureAlgorithm $algorithm): ?ActorKey
    {
        if (! (bool) config('federation.activitypub.http_signatures.generate_keys', true) || ! $algorithm->isGeneratable()) {
            return null;
        }

        $backoff = self::GENERATION_BACKOFF_KEY.$algorithm->value;

        if (Cache::has($backoff)) {
            return null;
        }

        try {
            return self::generate($profile, $algorithm);
        } catch (Throwable $e) {
            Cache::put($backoff, 1, 3600);

            Log::warning('ActorKeyService: unable to generate signing key, using RSA', [
                'profile_id' => $profile instanceof Profile ? $profile->id : null,
                'group_id' => $profile instanceof Group ? $profile->id : null,
                'algorithm' => $algorithm->value,
                'exception' => $e::class,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    protected static function ownerQuery(Profile|Group|null $profile)
    {
        if ($profile instanceof Group) {
            return ActorKey::query()->where('group_id', $profile->id)->whereNull('profile_id');
        }

        return $profile === null
            ? ActorKey::where('instance_actor', true)->whereNull('profile_id')
            : ActorKey::where('profile_id', $profile->id);
    }

    protected static function controllerId(Profile|Group|null $profile): string
    {
        return $profile === null ? (new InstanceActor)->permalink() : (string) $profile->permalink();
    }

    protected static function cacheKey(Profile|Group|null $profile): string
    {
        if ($profile instanceof Group) {
            return self::GROUP_CACHE_KEY.$profile->id;
        }

        return $profile === null ? self::INSTANCE_CACHE_KEY : self::LOCAL_CACHE_KEY.$profile->id;
    }

    protected static function isRemote(Profile|Group $actor): bool
    {
        return $actor instanceof Group ? ! $actor->local : $actor->domain !== null;
    }
}
