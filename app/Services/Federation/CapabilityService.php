<?php

namespace App\Services\Federation;

use App\Models\Instance;
use App\Services\ActivityPubFetchService;
use App\Services\GatedConversationService;
use App\Services\InstanceService;
use App\Util\ActivityPub\Helpers;
use Illuminate\Support\Facades\Cache;
use Throwable;

class CapabilityService
{
    public const CONTEXT = 'https://w3id.org/fep/844e';

    public const GATED_CONVERSATIONS = 'https://w3id.org/fep/3a95';

    public const APPLICATION_REL = 'https://www.w3.org/ns/activitystreams#Application';

    public const ACTOR_TYPES = ['Application', 'Service'];

    public const MAX_ENTRIES = 64;

    public const MAX_HREF = 500;

    public const CACHE_KEY = 'pf:federation:capabilities:v1:';

    public const CACHE_TTL = 3600;

    public static function local(): array
    {
        $implements = [];

        if (GatedConversationService::enabled()) {
            $implements[] = [
                'name' => 'FEP-3a95: Gated Conversations',
                'href' => self::GATED_CONVERSATIONS,
            ];
        }

        return $implements;
    }

    public static function decorateInstanceActor(array $actor): array
    {
        $implements = self::local();

        if ($implements === []) {
            return $actor;
        }

        $context = $actor['@context'] ?? [];
        $context = is_array($context) ? $context : [$context];

        if (! in_array(self::CONTEXT, $context, true)) {
            $context[] = self::CONTEXT;
        }

        $actor['@context'] = $context;
        $actor['implements'] = $implements;

        return $actor;
    }

    public static function parse(mixed $implements): array
    {
        if (is_array($implements) && isset($implements['href'])) {
            $implements = [$implements];
        }

        if (! is_array($implements) || ! array_is_list($implements)) {
            return [];
        }

        $hrefs = [];

        foreach (array_slice($implements, 0, self::MAX_ENTRIES) as $entry) {
            $href = self::normalize(is_array($entry) ? ($entry['href'] ?? null) : $entry);

            if ($href !== null) {
                $hrefs[] = $href;
            }
        }

        return array_values(array_unique($hrefs));
    }

    public static function implements(?string $domain, string $href): bool
    {
        $domain = strtolower(trim((string) $domain));
        $href = self::normalize($href);

        if ($domain === '' || $href === null) {
            return false;
        }

        $list = Cache::remember(self::CACHE_KEY.$domain, self::CACHE_TTL, function () use ($domain) {
            $capabilities = Instance::query()->where('domain', $domain)->value('capabilities');
            $capabilities = is_string($capabilities) ? json_decode($capabilities, true) : $capabilities;

            return is_array($capabilities) ? self::parse($capabilities['implements'] ?? []) : [];
        });

        return in_array($href, $list, true);
    }

    public static function supportsGatedConversations(?string $domain): bool
    {
        if (! $domain) {
            return false;
        }

        return strtolower((string) InstanceService::software($domain)) === 'pixelfed'
            && self::implements($domain, self::GATED_CONVERSATIONS);
    }

    public static function refresh(Instance $instance, ?string $actorUrl): void
    {
        $domain = strtolower((string) $instance->domain);

        if ($actorUrl === null) {
            self::store($instance, []);

            return;
        }

        if (strcasecmp((string) parse_url($actorUrl, PHP_URL_HOST), $domain) !== 0) {
            return;
        }

        $actor = self::fetchActor($actorUrl);

        if ($actor === null) {
            return;
        }

        self::store($instance, self::parse($actor['implements'] ?? []));
    }

    public static function forget(?string $domain): void
    {
        if ($domain) {
            Cache::forget(self::CACHE_KEY.strtolower($domain));
        }
    }

    private static function store(Instance $instance, array $implements): void
    {
        $instance->capabilities = ['implements' => $implements];
        $instance->capabilities_checked_at = now();
        $instance->save();

        self::forget($instance->domain);
    }

    private static function fetchActor(string $url): ?array
    {
        if (! Helpers::validateUrl($url)) {
            return null;
        }

        try {
            $body = ActivityPubFetchService::get($url);
        } catch (Throwable) {
            return null;
        }

        $actor = is_string($body) ? json_decode($body, true) : null;

        if (! is_array($actor) || ($actor['id'] ?? null) !== $url) {
            return null;
        }

        $types = is_array($actor['type'] ?? null) ? $actor['type'] : [$actor['type'] ?? null];

        return array_intersect(self::ACTOR_TYPES, $types) === [] ? null : $actor;
    }

    private static function normalize(mixed $href): ?string
    {
        if (! is_string($href) || $href === '' || strlen($href) > self::MAX_HREF) {
            return null;
        }

        if (! str_starts_with($href, 'https://') || filter_var($href, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        return rtrim($href, '/');
    }
}
