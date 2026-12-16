<?php

namespace App\Services\Federation;

use App\Models\Profile;
use App\Models\UserSetting;
use App\Services\AccountService;
use App\Services\PublicContentService;
use App\Services\UserFilterService;
use App\Util\ActivityPub\Helpers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class SignedFetchPolicy
{
    public const ACCOUNT_KEY = 'require_signed_fetch';

    public const ACTOR_TYPES = ['Person', 'Service', 'Application', 'Group', 'Organization'];

    public const KEY_ONLY_FIELDS = [
        '@context',
        'id',
        'type',
        'preferredUsername',
        'url',
        'inbox',
        'outbox',
        'followers',
        'following',
        'endpoints',
        'publicKey',
        'assertionMethod',
        'manuallyApprovesFollowers',
    ];

    private const ACCOUNT_CACHE = 'pf:signed-fetch:account:v1:';

    private const CONTENT_TYPES = ['application/activity+json', 'application/ld+json'];

    public static function federating(): bool
    {
        return (bool) config_cache('federation.activitypub.enabled');
    }

    public static function serverWide(): bool
    {
        return self::federating() && (
            (bool) config_cache('federation.activitypub.authorized_fetch')
            || FederationPolicy::island()
            || PublicContentService::restricted()
        );
    }

    public static function accountRequires(int|string|null $profileId): bool
    {
        if (! $profileId || ! self::federating()) {
            return false;
        }

        return (bool) Cache::remember(self::ACCOUNT_CACHE.$profileId, 86400, function () use ($profileId) {
            $userId = Profile::query()->whereKey($profileId)->whereNull('domain')->value('user_id');

            if (! $userId) {
                return false;
            }

            $other = UserSetting::query()->where('user_id', $userId)->first(['other'])?->other;

            return is_array($other) && (bool) ($other[self::ACCOUNT_KEY] ?? false);
        });
    }

    public static function forgetAccount(int|string $profileId): void
    {
        Cache::forget(self::ACCOUNT_CACHE.$profileId);
    }

    public static function required(?int $owner): bool
    {
        return self::serverWide() || self::accountRequires($owner);
    }

    public static function routeOwner(Request $request): ?int
    {
        $username = $request->route('username');

        if (! is_string($username) || $username === '') {
            return null;
        }

        $id = AccountService::usernameToId($username);

        return $id ? (int) $id : null;
    }

    public static function owner(Request $request, ?array $document): ?int
    {
        $owner = self::routeOwner($request);

        if ($owner !== null || $document === null) {
            return $owner;
        }

        foreach (['attributedTo', 'actor'] as $field) {
            $values = $document[$field] ?? null;

            foreach (is_array($values) && array_is_list($values) ? $values : [$values] as $value) {
                $url = is_array($value) ? ($value['id'] ?? null) : $value;
                $id = is_string($url) ? self::localActor($url) : null;

                if ($id !== null) {
                    return $id;
                }
            }
        }

        return null;
    }

    public static function isActivityPub(Response $response): bool
    {
        $type = strtolower((string) $response->headers->get('Content-Type'));

        foreach (self::CONTENT_TYPES as $candidate) {
            if (str_contains($type, $candidate)) {
                return true;
            }
        }

        return false;
    }

    public static function decode(Response $response): ?array
    {
        $content = $response->getContent();

        if (! is_string($content) || $content === '') {
            return null;
        }

        $document = json_decode($content, true);

        return is_array($document) && ! array_is_list($document) ? $document : null;
    }

    public static function isActor(array $document): bool
    {
        $types = array_filter((array) ($document['type'] ?? []), 'is_string');

        return array_intersect($types, self::ACTOR_TYPES) !== [] && isset($document['publicKey']);
    }

    public static function keyOnly(array $document): array
    {
        return array_intersect_key($document, array_flip(self::KEY_ONLY_FIELDS));
    }

    public static function hidden(Profile $signer, ?int $owner): bool
    {
        if ($owner === null) {
            return false;
        }

        $domain = $signer->domain ? strtolower($signer->domain) : null;

        if ($domain !== null && AccountService::blocksDomain($owner, $domain)) {
            return true;
        }

        return in_array((string) $signer->id, array_map('strval', UserFilterService::blocks($owner)), true);
    }

    private static function localActor(string $url): ?int
    {
        $host = parse_url($url, PHP_URL_HOST);
        $path = (string) parse_url($url, PHP_URL_PATH);

        if (! is_string($host) || ! Helpers::isLocalDomain(strtolower($host))) {
            return null;
        }

        if (! preg_match('#^/users/([^/]+)$#', $path, $match)) {
            return null;
        }

        $id = AccountService::usernameToId(rawurldecode($match[1]));

        return $id ? (int) $id : null;
    }
}
