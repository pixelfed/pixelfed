<?php

namespace App\Services;

use App\Services\Federation\CapabilityService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class NodeinfoService
{
    public const SCHEMA_REL = 'http://nodeinfo.diaspora.software/ns/schema/';

    public static function get($domain)
    {
        $links = self::links($domain);

        return $links === null ? false : self::document($links);
    }

    public static function links($domain): ?array
    {
        $url = 'https://'.$domain;
        $wk = $url.'/.well-known/nodeinfo';

        try {
            $res = Http::withOptions([
                'allow_redirects' => false,
            ])
                ->withHeaders(self::headers())
                ->timeout(5)
                ->get($wk);
        } catch (RequestException|ConnectionException|\Exception $e) {
            return null;
        }

        if (! $res) {
            return null;
        }

        $json = $res->json();

        if (! is_array($json) || ! isset($json['links']) || ! is_array($json['links'])) {
            return null;
        }

        $links = isset($json['links']['href']) ? [$json['links']] : $json['links'];
        $host = parse_url($url, PHP_URL_HOST);
        $valid = [];

        foreach ($links as $link) {
            if (! is_array($link) || ! is_string($link['href'] ?? null)) {
                continue;
            }

            if (parse_url($link['href'], PHP_URL_HOST) !== $host) {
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

        try {
            $res = Http::withOptions([
                'allow_redirects' => false,
            ])
                ->withHeaders(self::headers())
                ->timeout(5)
                ->get($href);
        } catch (RequestException|ConnectionException|\Exception) {
            return false;
        }

        return $res->json();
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
