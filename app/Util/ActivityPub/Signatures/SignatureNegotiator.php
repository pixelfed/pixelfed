<?php

namespace App\Util\ActivityPub\Signatures;

use Illuminate\Support\Facades\Cache;
use Throwable;

final class SignatureNegotiator
{
    public const string CACHE_KEY = 'pf:ap:http-signature:format:';

    public const array DEFAULT_FALLBACK_STATUSES = [400, 401];

    public static function defaultFormat(): SignatureFormat
    {
        return SignatureFormat::fromConfig(config('federation.activitypub.http_signatures.format'));
    }

    public static function algorithm(): SignatureAlgorithm
    {
        return SignatureAlgorithm::fromConfig(config('federation.activitypub.http_signatures.algorithm'));
    }

    public static function acceptedAlgorithms(): array
    {
        $configured = config('federation.activitypub.http_signatures.accepted_algorithms');

        if (is_string($configured)) {
            $configured = explode(',', $configured);
        }

        if (! is_array($configured) || $configured === []) {
            return SignatureAlgorithm::supported();
        }

        $accepted = [];

        foreach ($configured as $value) {
            $algorithm = is_string($value) ? SignatureAlgorithm::tryFrom(strtolower(trim($value))) : null;

            if ($algorithm && $algorithm->isSupported() && ! in_array($algorithm, $accepted, true)) {
                $accepted[] = $algorithm;
            }
        }

        return $accepted;
    }

    public static function maxAge(): int
    {
        return max(60, (int) config('federation.activitypub.http_signatures.max_age', 43200));
    }

    public static function clockSkew(): int
    {
        return max(0, (int) config('federation.activitypub.http_signatures.clock_skew', 3600));
    }

    public static function preferred(?string $url): SignatureFormat
    {
        $default = self::defaultFormat();
        $host = self::host($url);

        if ($host === null) {
            return $default;
        }

        try {
            $cached = Cache::get(self::CACHE_KEY.$host);
        } catch (Throwable) {
            return $default;
        }

        return is_string($cached) ? (SignatureFormat::tryFrom($cached) ?? $default) : $default;
    }

    public static function fallback(SignatureFormat $used, ?int $status): ?SignatureFormat
    {
        if ($status === null || ! (bool) config('federation.activitypub.http_signatures.fallback', true)) {
            return null;
        }

        $statuses = config('federation.activitypub.http_signatures.fallback_statuses', self::DEFAULT_FALLBACK_STATUSES);

        if (is_string($statuses)) {
            $statuses = explode(',', $statuses);
        }

        $statuses = array_map('intval', is_array($statuses) ? $statuses : self::DEFAULT_FALLBACK_STATUSES);

        return in_array($status, $statuses, true) ? $used->other() : null;
    }

    public static function remember(?string $url, SignatureFormat $format): void
    {
        $host = self::host($url);

        if ($host === null) {
            return;
        }

        try {
            Cache::put(self::CACHE_KEY.$host, $format->value, now()->addDays(self::rememberDays()));
        } catch (Throwable) {
        }
    }

    public static function observeInbound(?string $url, SignatureFormat $format): void
    {
        if ($format !== SignatureFormat::Rfc9421 || ! (bool) config('federation.activitypub.http_signatures.learn_inbound', true)) {
            return;
        }

        $host = self::host($url);

        if ($host === null || self::defaultFormat() === SignatureFormat::Rfc9421) {
            return;
        }

        try {
            Cache::add(self::CACHE_KEY.$host, $format->value, now()->addDays(self::rememberDays()));
        } catch (Throwable) {
        }
    }

    public static function forget(?string $url): void
    {
        $host = self::host($url);

        if ($host !== null) {
            Cache::forget(self::CACHE_KEY.$host);
        }
    }

    public static function host(?string $url): ?string
    {
        if (! is_string($url) || $url === '') {
            return null;
        }

        $host = str_contains($url, '://') ? parse_url($url, PHP_URL_HOST) : $url;

        if (! is_string($host) || $host === '') {
            return null;
        }

        return strtolower(rtrim($host, '.'));
    }

    private static function rememberDays(): int
    {
        return max(1, (int) config('federation.activitypub.http_signatures.remember_days', 30));
    }
}
