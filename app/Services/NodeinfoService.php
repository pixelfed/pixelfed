<?php

namespace App\Services;

use App\Services\Federation\CapabilityService;
use App\Util\ActivityPub\Helpers;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class NodeinfoService
{
    public const SCHEMA_REL = 'http://nodeinfo.diaspora.software/ns/schema/';

    private const MAX_BYTES = 1048576;

    public static function get($domain)
    {
        $links = self::links($domain);

        return $links === null ? false : self::document($links);
    }

    public static function links($domain): ?array
    {
        $url = 'https://'.$domain;
        $host = Helpers::normalizeHost((string) parse_url($url, PHP_URL_HOST));

        if ($host === null) {
            return null;
        }

        $res = self::fetch($url.'/.well-known/nodeinfo');

        if (! $res) {
            return null;
        }

        $json = $res->json();

        if (! is_array($json) || ! isset($json['links']) || ! is_array($json['links'])) {
            return null;
        }

        $links = isset($json['links']['href']) ? [$json['links']] : $json['links'];
        $valid = [];

        foreach ($links as $link) {
            if (! is_array($link) || ! is_string($link['href'] ?? null)) {
                continue;
            }

            if (Helpers::normalizeHost((string) parse_url($link['href'], PHP_URL_HOST)) !== $host) {
                continue;
            }

            $valid[] = [
                'rel' => is_string($link['rel'] ?? null) ? $link['rel'] : null,
                'href' => $link['href'],
            ];
        }

        if ($valid === []) {
            Log::debug('NodeinfoService: malformed links array', [
                'domain' => $domain,
                'links' => $json['links'],
            ]);

            return null;
        }

        return $valid;
    }

    public static function document(array $links)
    {
        $href = self::nodeinfoHref($links);

        if ($href === null) {
            return false;
        }

        $res = self::fetch($href);

        return $res ? $res->json() : false;
    }

    public static function nodeinfoHref(array $links): ?string
    {
        $schemas = array_values(array_filter(
            $links,
            fn (array $link) => is_string($link['rel']) && str_starts_with($link['rel'], self::SCHEMA_REL)
        ));

        if ($schemas !== []) {
            usort($schemas, fn (array $a, array $b) => strnatcmp($b['rel'], $a['rel']));

            return $schemas[0]['href'];
        }

        foreach ($links as $link) {
            if ($link['rel'] !== CapabilityService::APPLICATION_REL) {
                return $link['href'];
            }
        }

        return null;
    }

    public static function applicationHref(array $links): ?string
    {
        foreach ($links as $link) {
            if ($link['rel'] === CapabilityService::APPLICATION_REL) {
                return $link['href'];
            }
        }

        return null;
    }

    private static function fetch(string $url): ?Response
    {
        $url = Helpers::validateUrl($url);

        if (! $url) {
            return null;
        }

        $host = (string) parse_url($url, PHP_URL_HOST);
        $port = parse_url($url, PHP_URL_PORT) ?: 443;
        $ips = Helpers::resolvePublicIps($host);

        if ($ips === []) {
            return null;
        }

        $addresses = implode(',', array_map(
            fn (string $ip) => str_contains($ip, ':') ? '['.$ip.']' : $ip,
            $ips
        ));

        try {
            return Http::withOptions([
                'allow_redirects' => false,
                'protocols' => ['https'],
                'progress' => static fn (int $total, int $received): bool => $total > self::MAX_BYTES || $received > self::MAX_BYTES,
                'curl' => [
                    CURLOPT_RESOLVE => [$host.':'.$port.':'.$addresses],
                    CURLOPT_FRESH_CONNECT => true,
                    CURLOPT_FORBID_REUSE => true,
                ],
            ])
                ->withHeaders(self::headers())
                ->timeout(5)
                ->get($url);
        } catch (\Throwable) {
            return null;
        }
    }

    private static function headers(): array
    {
        $version = config('pixelfed.version');
        $appUrl = config('app.url');

        return [
            'Accept' => 'application/json',
            'User-Agent' => "(Pixelfed/{$version}; +{$appUrl})",
        ];
    }
}
