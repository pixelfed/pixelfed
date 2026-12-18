<?php

namespace App\Services;

use App\Models\Profile;
use App\Services\Federation\FederationPolicy;

class StarterKitConsentService
{
    public const string AUTOMATIC = 'automatic';

    public const string MANUAL = 'manual';

    public const string DENIED = 'denied';

    public const string UNKNOWN = 'unknown';

    public const string MISSING = 'missing';

    public const string KEY_PUBLIC = 'public';

    public const string KEY_FOLLOWERS = 'followers';

    public const string KEY_FOLLOWING = 'following';

    public const string KEY_UNSUPPORTED = 'unsupported_policy';

    public const string REASON_HIDDEN = 'hidden';

    public const string REASON_NOBODY = 'nobody';

    public const array KEYS = [self::KEY_PUBLIC, self::KEY_FOLLOWERS, self::KEY_FOLLOWING, self::KEY_UNSUPPORTED];

    private const array PUBLIC_URIS = ['https://www.w3.org/ns/activitystreams#Public', 'as:Public', 'Public'];

    /**
     * @return array{automatic: list<string>, manual: list<string>}|null
     */
    public static function parseActor(array $actor): ?array
    {
        $policy = $actor['interactionPolicy']['canFeature'] ?? null;

        if (! is_array($policy)) {
            return null;
        }

        $followers = FollowersSyncService::followersUrlFromActor($actor);
        $following = is_string($actor['following'] ?? null) ? $actor['following'] : null;
        $self = is_string($actor['id'] ?? null) ? $actor['id'] : null;

        return [
            'automatic' => self::keys($policy['automaticApproval'] ?? [], $followers, $following, $self),
            'manual' => self::keys($policy['manualApproval'] ?? [], $followers, $following, $self),
        ];
    }

    /**
     * @return array{automatic: list<string>, manual: list<string>}|null
     */
    public static function policyFor(Profile $profile): ?array
    {
        if ($profile->domain === null) {
            $automatic = match (FeaturedCollectionService::policy($profile)) {
                FeaturedCollectionService::POLICY_EVERYONE => [self::KEY_PUBLIC],
                FeaturedCollectionService::POLICY_FOLLOWERS => [self::KEY_FOLLOWERS],
                default => [],
            };

            return ['automatic' => $automatic, 'manual' => []];
        }

        $value = $profile->feature_approval;

        if (! is_array($value)) {
            return null;
        }

        return [
            'automatic' => self::known($value['automatic'] ?? []),
            'manual' => self::known($value['manual'] ?? []),
        ];
    }

    /**
     * @return array{automatic: list<string>, manual: list<string>, current_user: string}
     */
    public static function featureApproval(Profile $profile): array
    {
        $policy = self::policyFor($profile);

        return [
            'automatic' => $policy === null ? [] : $policy['automatic'],
            'manual' => $policy === null ? [] : $policy['manual'],
            'current_user' => $policy === null ? self::MISSING : self::UNKNOWN,
        ];
    }

    /**
     * @param  array<string, mixed>  $account
     * @return array<string, mixed>
     */
    public static function withViewer(array $account, ?int $viewerId): array
    {
        if (! $viewerId || ! isset($account['id'], $account['feature_approval']) || ! is_array($account['feature_approval'])) {
            return $account;
        }

        $viewer = Profile::query()->find($viewerId);
        $target = Profile::query()->find((int) $account['id']);

        if ($target) {
            app(RemoteActorRefresher::class)->withFeaturePolicy($target, false);
        }

        if ($viewer && $target) {
            $account['feature_approval']['current_user'] = self::decision($viewer, $target);
        }

        return $account;
    }

    public static function decision(Profile $curator, Profile $target): string
    {
        if (self::excluded($curator, $target)) {
            return self::DENIED;
        }

        $policy = self::policyFor($target);

        if ($policy === null) {
            return self::MISSING;
        }

        if (self::matches($policy['automatic'], $curator, $target)) {
            return self::AUTOMATIC;
        }

        if (self::matches($policy['manual'], $curator, $target)) {
            return self::MANUAL;
        }

        if (in_array(self::KEY_UNSUPPORTED, [...$policy['automatic'], ...$policy['manual']], true)) {
            return self::UNKNOWN;
        }

        return self::DENIED;
    }

    public static function addable(string $decision): bool
    {
        return in_array($decision, [self::AUTOMATIC, self::MANUAL], true);
    }

    public static function reason(Profile $curator, Profile $target, ?string $decision = null): ?string
    {
        $decision ??= self::decision($curator, $target);

        if (self::addable($decision)) {
            return null;
        }

        if ($decision === self::MISSING || $decision === self::UNKNOWN) {
            return $decision;
        }

        if (self::excluded($curator, $target)) {
            return self::REASON_HIDDEN;
        }

        $policy = self::policyFor($target);
        $keys = [...($policy['automatic'] ?? []), ...($policy['manual'] ?? [])];

        foreach ([self::KEY_FOLLOWERS, self::KEY_FOLLOWING] as $key) {
            if (in_array($key, $keys, true)) {
                return $key;
            }
        }

        return self::REASON_NOBODY;
    }

    protected static function excluded(Profile $curator, Profile $target): bool
    {
        if ($curator->id === $target->id || $curator->status !== null || $target->status !== null || $target->deleted_at) {
            return true;
        }

        if (CollectionService::blocksEither((int) $curator->id, (int) $target->id)) {
            return true;
        }

        if ($target->domain === null) {
            return false;
        }

        $domain = strtolower($target->domain);

        return ! FederationPolicy::allows($domain) || CollectionService::blocksDomain((int) $curator->id, $domain);
    }

    /**
     * @param  list<string>  $keys
     */
    protected static function matches(array $keys, Profile $curator, Profile $target): bool
    {
        foreach ($keys as $key) {
            if ($key === self::KEY_PUBLIC) {
                return true;
            }

            if ($key === self::KEY_FOLLOWERS && FollowerService::follows((string) $curator->id, (string) $target->id)) {
                return true;
            }

            if ($key === self::KEY_FOLLOWING && FollowerService::follows((string) $target->id, (string) $curator->id)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    protected static function keys(mixed $values, ?string $followers, ?string $following, ?string $self): array
    {
        $values = is_array($values) && array_is_list($values) ? $values : [$values];
        $keys = [];

        foreach ($values as $value) {
            $value = is_array($value) ? ($value['id'] ?? null) : $value;

            if (! is_string($value) || $value === '') {
                continue;
            }

            $key = match (true) {
                in_array($value, self::PUBLIC_URIS, true) => self::KEY_PUBLIC,
                $followers !== null && $value === $followers => self::KEY_FOLLOWERS,
                $following !== null && $value === $following => self::KEY_FOLLOWING,
                $self !== null && $value === $self => null,
                default => self::KEY_UNSUPPORTED,
            };

            if ($key !== null && ! in_array($key, $keys, true)) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    /**
     * @return list<string>
     */
    protected static function known(mixed $values): array
    {
        return array_values(array_unique(array_filter(is_array($values) ? $values : [], fn ($v) => is_string($v) && in_array($v, self::KEYS, true))));
    }
}
