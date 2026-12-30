<?php

namespace App\Services;

use App\Models\Profile;
use App\Services\Federation\FederationPolicy;
use App\Util\ActivityPub\Helpers;
use App\Util\ActivityPub\HttpSignature;
use App\Util\ActivityPub\Signatures\SignatureFormat;
use App\Util\ActivityPub\Signatures\SignatureNegotiator;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use League\Uri\BaseUri;
use Psr\Http\Message\ResponseInterface;

class ActivityPubFetchService
{
    const CACHE_KEY = 'pf:services:apfetchs:';

    private const int MAX_REDIRECTS = 2;

    private const MAX_RESPONSE_SIZE = 2 * 1024 * 1024;

    /**
     * Statuses worth another attempt later. Everything else in the 4xx
     * range (401, 403, 404, 410...) is the remote telling us no.
     */
    private const array TRANSIENT_STATUSES = [408, 425, 429];

    /**
     * Whether the most recent failed fetch in this process looked temporary
     * (timeout, connection error, DNS, 5xx, 429) rather than permanent.
     * Null when the last fetch did not fail.
     */
    private static ?bool $lastFailureTransient = null;

    private static ?string $lastEtag = null;

    private static bool $lastNotModified = false;

    /**
     * True when the fetch that just returned nothing failed in a way that
     * is likely to work if tried again later. Only meaningful right after
     * a call to get() or fetchRequest() came back empty.
     */
    public static function lastFailureWasTransient(): bool
    {
        return self::$lastFailureTransient === true;
    }

    private static function isTransientStatus(int $status): bool
    {
        return $status >= 500 || in_array($status, self::TRANSIENT_STATUSES, true);
    }

    /**
     * Record why a fetch failed. Always returns null so call sites can
     * `return self::failed(...)`.
     */
    private static function failed(bool $transient): null
    {
        self::$lastFailureTransient = $transient;

        return null;
    }

    public static function get($url, $validateUrl = true)
    {
        self::$lastFailureTransient = null;

        $url = Helpers::validateUrl($url);

        if (! $url || ! FederationPolicy::allowsUrl($url)) {
            self::failed(false);

            return false;
        }

        $host = parse_url($url, PHP_URL_HOST);

        if (! $host) {
            self::failed(false);

            return false;
        }

        $domainKey = base64_encode(strtolower($host));
        $urlKey = hash('sha256', $url);
        $key = self::CACHE_KEY.$domainKey.':'.$urlKey;

        return Cache::remember($key, 450, function () use ($url) {
            return self::fetchRequest($url);
        });
    }

    public static function validateUrl($url)
    {
        return Helpers::validateUrl($url);
    }

    public static function getConditional(string $url, ?string $etag = null): ?string
    {
        $body = self::fetchRequest($url, false, $etag ? ['If-None-Match' => $etag] : []);

        return is_string($body) ? $body : null;
    }

    public static function status(string $url): ?int
    {
        $url = Helpers::validateUrl($url);
        $host = $url ? parse_url($url, PHP_URL_HOST) : null;

        if (! $url || ! $host || ! FederationPolicy::allows($host)) {
            return null;
        }

        $ips = Helpers::resolvePublicIps($host);

        if ($ips === []) {
            return null;
        }

        try {
            return self::send($url, $host, parse_url($url, PHP_URL_PORT) ?: 443, $ips, self::signedHeaders($url))->status();
        } catch (RequestException $e) {
            return $e->response->status();
        } catch (\Throwable) {
            return null;
        }
    }

    public static function lastEtag(): ?string
    {
        return self::$lastEtag;
    }

    public static function notModified(): bool
    {
        return self::$lastNotModified;
    }

    public static function fetchRequest($url, $returnJsonFormat = false, array $extraHeaders = [], ?Profile $signer = null, bool $direct = false, ?int &$freshFor = null)
    {
        self::$lastFailureTransient = null;
        self::$lastEtag = null;
        self::$lastNotModified = false;

        $currentUrl = $url;

        for ($redirects = 0; $redirects <= self::MAX_REDIRECTS; $redirects++) {
            $currentUrl = Helpers::validateUrl($currentUrl);

            if (! $currentUrl || ! FederationPolicy::allowsUrl($currentUrl)) {
                return self::failed(false);
            }

            $host = parse_url($currentUrl, PHP_URL_HOST);
            $port = parse_url($currentUrl, PHP_URL_PORT) ?: 443;

            if (! $host) {
                return self::failed(false);
            }

            $ips = Helpers::resolvePublicIps($host);

            if ($ips === []) {
                // A host that just delivered to us but does not resolve is
                // far more likely a DNS blip than a dead domain.
                return self::failed(true);
            }

            $format = SignatureNegotiator::preferred($currentUrl);
            $res = null;

            for ($attempt = 0; $attempt < 2; $attempt++) {
                try {
                    $res = self::send($currentUrl, $host, $port, $ips, [...self::signedHeaders($currentUrl, $format, $signer), ...$extraHeaders]);
                } catch (RequestException $e) {
                    if ($direct && $e->response->status() === 410 && self::hasValidContentType($e->response)) {
                        $tombstone = json_decode($e->response->body(), true, 64);

                        if (($tombstone['type'] ?? null) === 'Tombstone' && ($tombstone['id'] ?? null) === $url) {
                            return $returnJsonFormat ? $tombstone : $e->response->body();
                        }
                    }

                    $fallback = $attempt === 0 ? SignatureNegotiator::fallback($format, $e->response->status()) : null;

                    if ($fallback !== null) {
                        $format = $fallback;

                        continue;
                    }

                    return self::failed(self::isTransientStatus($e->response->status()));
                } catch (ConnectionException $e) {
                    return self::failed(true);
                } catch (\Throwable $e) {
                    return self::failed(false);
                }

                if ($attempt > 0 && $res->successful()) {
                    SignatureNegotiator::remember($currentUrl, $format);
                }

                break;
            }

            if ($res === null) {
                return self::failed(false);
            }

            if (in_array($res->status(), [301, 302, 303, 307, 308], true)) {
                if ($direct || $signer || $redirects >= self::MAX_REDIRECTS) {
                    return self::failed(false);
                }

                $location = $res->header('Location');

                if (! $location) {
                    return self::failed(false);
                }

                $nextUrl = self::resolveRedirect($currentUrl, $location);

                if (! $nextUrl) {
                    return self::failed(false);
                }

                $currentUrl = $nextUrl;

                continue;
            }

            if ($res->status() === 304 && $extraHeaders !== []) {
                self::$lastNotModified = true;

                return null;
            }

            if (! $res->ok()) {
                return self::failed(self::isTransientStatus($res->status()));
            }

            if (! self::hasValidContentType($res)) {
                return self::failed(false);
            }

            if (($res->toPsrResponse()->getBody()->getSize() ?? 0) > self::MAX_RESPONSE_SIZE) {
                return self::failed(false);
            }

            $body = $res->body();
            $etag = $res->header('ETag');
            self::$lastEtag = is_string($etag) && $etag !== '' && strlen($etag) <= 255 ? $etag : null;

            if (
                $body === '' ||
                strlen($body) > self::MAX_RESPONSE_SIZE
            ) {
                return self::failed(false);
            }

            if (! self::speaksForItsServer($body, (string) $url, $currentUrl)) {
                return self::failed(false);
            }

            if ($freshFor !== null) {
                $control = $res->header('Cache-Control') ?? '';

                if (preg_match('/(?:^|,)\s*max-age\s*=\s*"?([0-9]+)/i', $control, $matches)) {
                    $freshFor = min($freshFor, (int) $matches[1]);
                }

                $freshFor = max(0, $freshFor - max(0, (int) $res->header('Age')));
            }

            if (! $returnJsonFormat) {
                return $body;
            }

            try {
                return json_decode(
                    $body,
                    true,
                    64,
                    JSON_THROW_ON_ERROR
                );
            } catch (\JsonException) {
                return self::failed(false);
            }
        }

    }

    private static function speaksForItsServer(string $body, string $requestedUrl, string $servedFrom): bool
    {
        $document = json_decode($body, true);

        if (! is_array($document)) {
            return false;
        }

        $id = $document['id'] ?? null;

        return Helpers::sameServer(is_string($id) && $id !== '' ? $id : $requestedUrl, $servedFrom);
    }

    private static function send(string $url, string $host, int $port, array $ips, array $headers)
    {
        return Http::withOptions([
            'allow_redirects' => false,

            'progress' => static fn (int $total, int $received): bool => $received > self::MAX_RESPONSE_SIZE,

            'curl' => [
                CURLOPT_RESOLVE => [
                    self::buildResolveEntry(
                        $host,
                        $port,
                        $ips
                    ),
                ],

                CURLOPT_FRESH_CONNECT => true,
                CURLOPT_FORBID_REUSE => true,
            ],

            'on_headers' => function (ResponseInterface $response) {
                $length = $response->getHeaderLine('Content-Length');

                if (
                    $length !== '' &&
                    ctype_digit($length) &&
                    (int) $length > self::MAX_RESPONSE_SIZE
                ) {
                    throw new \RuntimeException(
                        'ActivityPub response exceeds maximum size'
                    );
                }
            },
        ])
            ->withHeaders($headers)
            ->timeout(15)
            ->connectTimeout(5)
            ->retry(
                2,
                250,
                fn ($exception) => ! $exception instanceof RequestException
                    || self::isTransientStatus($exception->response->status())
            )
            ->get($url);
    }

    private static function signedHeaders(string $url, ?SignatureFormat $format = null, ?Profile $signer = null): array
    {
        $baseHeaders = [
            'Accept' => 'application/activity+json',
        ];

        if ($signer) {
            $format ??= SignatureNegotiator::preferred($url);
            $key = ActorKeyService::signingKey($signer, $format);

            if (! $key) {
                throw new \RuntimeException('Signing key unavailable');
            }

            return HttpSignature::signWith($key, $format, 'get', $url, false, $baseHeaders) + $baseHeaders;
        }

        $headers = HttpSignature::instanceActorSign(
            $url,
            false,
            $baseHeaders,
            'get',
            $format
        );

        $headers['Accept'] = 'application/activity+json';

        $headers['User-Agent'] =
            'PixelFedBot/1.0.0 (Pixelfed/'.
            config('pixelfed.version').
            '; +'.
            config('app.url').
            ')';

        return $headers;
    }

    private static function buildResolveEntry(
        string $host,
        int $port,
        array $ips
    ): string {
        $addresses = array_map(function ($ip) {
            return str_contains($ip, ':')
                ? '['.$ip.']'
                : $ip;
        }, $ips);

        return $host.':'.$port.':'.implode(',', $addresses);
    }

    private static function resolveRedirect(
        string $baseUrl,
        string $location
    ): ?string {
        $location = trim($location);

        if (
            $location === '' ||
            preg_match('/[\x00-\x20\x7f]/', $location)
        ) {
            return null;
        }

        try {
            $resolved = BaseUri::from($baseUrl)->resolve($location);

            $url = (string) $resolved;

            return Helpers::validateUrl($url)
                ? $url
                : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private static function hasValidContentType($res): bool
    {
        $contentType = $res->header('Content-Type');

        if (! $contentType) {
            return false;
        }

        $contentTypeParts = array_map(
            'trim',
            explode(';', $contentType)
        );

        $mediaType = strtolower($contentTypeParts[0]);

        if (! in_array($mediaType, [
            'application/activity+json',
            'application/ld+json',
        ], true)) {
            return false;
        }

        if ($mediaType !== 'application/ld+json') {
            return true;
        }

        foreach (array_slice($contentTypeParts, 1) as $param) {
            if (stripos($param, 'profile=') !== 0) {
                continue;
            }

            $profile = trim(
                substr($param, strlen('profile=')),
                " \"'"
            );

            if ($profile === 'https://www.w3.org/ns/activitystreams') {
                return true;
            }
        }

        return false;
    }
}
