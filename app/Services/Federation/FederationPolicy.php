<?php

namespace App\Services\Federation;

use App\Services\InstanceService;
use App\Util\ActivityPub\Helpers;
use Closure;

class FederationPolicy
{
    public const ISLAND_KEY = 'federation.activitypub.island';

    public const NOT_ALLOWED = 'not_allowed';

    private const SET_MEMO_LIMIT = 8;

    private static array $sets = [];

    public static function normalize(mixed $host): string
    {
        if (! is_string($host)) {
            return '';
        }

        return strtolower(rtrim(trim($host), '.'));
    }

    public static function host(mixed $url): string
    {
        if (! is_string($url) || $url === '') {
            return '';
        }

        return self::normalize(parse_url($url, PHP_URL_HOST));
    }

    public static function federating(): bool
    {
        return (bool) config_cache('federation.activitypub.enabled');
    }

    public static function island(): bool
    {
        return self::federating() && (bool) config_cache(self::ISLAND_KEY);
    }

    public static function allows(mixed $host): bool
    {
        return self::gate()($host);
    }

    public static function gate(?bool $island = null): Closure
    {
        $banned = self::set(self::bannedDomains());
        $island ??= self::island();

        if (! $island) {
            return function (mixed $host) use ($banned): bool {
                $host = self::normalize($host);

                return $host === '' || ! isset($banned[$host]);
            };
        }

        $local = self::set(Helpers::localDomains());
        [$exact, $suffixes] = self::split(InstanceService::getAllowedDomains());

        return function (mixed $host) use ($banned, $local, $exact, $suffixes): bool {
            $host = self::normalize($host);

            if ($host === '' || isset($local[$host])) {
                return true;
            }

            if (isset($banned[$host])) {
                return false;
            }

            if (isset($exact[$host])) {
                return true;
            }

            foreach ($suffixes as $domain) {
                if (str_ends_with($host, '.'.$domain)) {
                    return true;
                }
            }

            return false;
        };
    }

    public static function urlGate(?bool $island = null): Closure
    {
        $gate = self::gate($island);

        return fn (mixed $url): bool => $gate(self::host($url));
    }

    public static function accountGate(): Closure
    {
        $gate = self::gate();

        return fn (mixed $account): bool => ! is_array($account) || $gate(self::host($account['url'] ?? null));
    }

    public static function statusGate(): Closure
    {
        $account = self::accountGate();

        return function (mixed $status) use ($account): bool {
            if (! is_array($status)) {
                return true;
            }

            if (! $account($status['account'] ?? null)) {
                return false;
            }

            $reblog = $status['reblog'] ?? null;

            return ! is_array($reblog) || $account($reblog['account'] ?? null);
        };
    }

    public static function notificationGate(): Closure
    {
        $account = self::accountGate();
        $status = self::statusGate();

        return fn (mixed $notification): bool => ! is_array($notification)
            || ($account($notification['account'] ?? null) && $status($notification['status'] ?? null));
    }

    public static function participantsGate(): Closure
    {
        $account = self::accountGate();

        return function (mixed $accounts) use ($account): bool {
            if (! is_array($accounts) || $accounts === []) {
                return true;
            }

            foreach ($accounts as $item) {
                if ($account($item)) {
                    return true;
                }
            }

            return false;
        };
    }

    public static function scope(mixed $query, string $column): mixed
    {
        $banned = self::bannedDomains();

        if (! self::island()) {
            return $banned === [] ? $query : $query->where(fn ($q) => $q->whereNull($column)->orWhereNotIn($column, $banned));
        }

        [$exact, $suffixes] = self::split(InstanceService::getAllowedDomains());
        $hosts = array_values(array_unique([...array_keys($exact), ...array_keys(self::set(Helpers::localDomains()))]));

        return $query->where(function ($q) use ($column, $hosts, $suffixes, $banned) {
            $q->whereNull($column)->orWhere(function ($w) use ($column, $hosts, $suffixes, $banned) {
                $w->where(function ($match) use ($column, $hosts, $suffixes) {
                    $match->whereIn($column, $hosts === [] ? [''] : $hosts);

                    foreach ($suffixes as $domain) {
                        $match->orWhere($column, 'like', '%.'.addcslashes($domain, '%_\\'));
                    }
                });

                if ($banned !== []) {
                    $w->whereNotIn($column, $banned);
                }
            });
        });
    }

    public static function allowsUrl(mixed $url): bool
    {
        return self::allows(self::host($url));
    }

    public static function banned(mixed $host): bool
    {
        $host = self::normalize($host);

        return $host !== '' && isset(self::set(self::bannedDomains())[$host]);
    }

    public static function bannedUrl(mixed $url): bool
    {
        return self::banned(self::host($url));
    }

    public static function bannedDomains(): array
    {
        return array_values(array_filter((array) InstanceService::getBannedDomains(), 'is_string'));
    }

    public static function allowlisted(mixed $host): bool
    {
        return self::matches(self::normalize($host), InstanceService::getAllowedDomains());
    }

    public static function lookupHost(string $query): ?string
    {
        $term = trim($query);

        if (preg_match('#^https?://#i', $term)) {
            $host = self::host($term);

            return $host !== '' ? $host : null;
        }

        if (preg_match('/^@?[^\s@]+@([^\s@\/]+\.[^\s@\/]+)$/', $term, $match)) {
            return self::normalize($match[1]);
        }

        return null;
    }

    public static function matches(string $host, array $entries): bool
    {
        $host = self::normalize($host);

        if ($host === '') {
            return false;
        }

        foreach ($entries as $entry) {
            $domain = self::normalize(is_array($entry) ? ($entry['domain'] ?? null) : $entry);

            if ($domain === '') {
                continue;
            }

            if ($host === $domain) {
                return true;
            }

            if (is_array($entry) && ! empty($entry['subdomains']) && str_ends_with($host, '.'.$domain)) {
                return true;
            }
        }

        return false;
    }

    public static function set(array $domains): array
    {
        $domains = array_values(array_filter($domains, 'is_string'));
        $key = hash('xxh128', implode("\n", $domains));

        if (isset(self::$sets[$key])) {
            return self::$sets[$key];
        }

        if (count(self::$sets) >= self::SET_MEMO_LIMIT) {
            self::$sets = [];
        }

        $set = [];
        foreach ($domains as $domain) {
            $normalized = self::normalize($domain);
            if ($normalized !== '') {
                $set[$normalized] = true;
            }
        }

        return self::$sets[$key] = $set;
    }

    private static function split(array $entries): array
    {
        $exact = [];
        $suffixes = [];

        foreach ($entries as $entry) {
            $domain = self::normalize(is_array($entry) ? ($entry['domain'] ?? null) : $entry);

            if ($domain === '') {
                continue;
            }

            $exact[$domain] = true;

            if (is_array($entry) && ! empty($entry['subdomains'])) {
                $suffixes[$domain] = $domain;
            }
        }

        return [$exact, array_values($suffixes)];
    }
}
