<?php

namespace App\Services\LinkPreviews;

use App\Util\ActivityPub\Helpers;
use League\Uri\BaseUri;
use Throwable;

class LocalLinkPreviewFetcher implements LinkPreviewFetcher
{
    public const int MAX_BYTES = 524288;

    protected const int REDIRECTS = 3;

    protected const int CONNECT_TIMEOUT = 3;

    protected const int TIMEOUT = 6;

    public function __construct(protected LinkPreviewParser $parser) {}

    public function fetch(string $url): LinkPreviewResult
    {
        $page = $this->download($url);

        if (is_string($page)) {
            return LinkPreviewResult::failed($page);
        }

        if ($page['status'] === 404 || $page['status'] === 410) {
            return LinkPreviewResult::failed(LinkPreviewResult::GONE);
        }

        if ($page['status'] < 200 || $page['status'] >= 300) {
            return LinkPreviewResult::failed(LinkPreviewResult::HTTP_ERROR);
        }

        $mime = strtolower(trim(explode(';', (string) $page['type'])[0]));

        if (! in_array($mime, ['text/html', 'application/xhtml+xml'], true)) {
            return LinkPreviewResult::failed(LinkPreviewResult::UNSUPPORTED_TYPE);
        }

        $result = $this->parser->parse($page['body'], $page['url'], $page['type']);

        if (! $result->ok()) {
            return $result;
        }

        return new LinkPreviewResult(
            title: $result->title,
            description: $result->description,
            siteName: $result->siteName,
            imageUrl: $result->imageUrl,
            activitypub: $result->activitypub,
            maxAge: $this->maxAge($page['cache']),
        );
    }

    /**
     * @return array{url: string, status: int, type: string|null, cache: string|null, body: string}|string
     */
    protected function download(string $url): array|string
    {
        $current = (string) preg_replace('~^http://~i', 'https://', $url);

        for ($hop = 0; $hop <= self::REDIRECTS; $hop++) {
            $check = Helpers::validateUrlWithReason($current, false, true);

            if (! $check['url']) {
                return in_array($check['reason'], [Helpers::URL_BANNED, Helpers::URL_PRIVATE_IP], true)
                    ? LinkPreviewResult::BLOCKED_HOST
                    : LinkPreviewResult::INVALID_URL;
            }

            $current = $check['url'];
            $host = Helpers::normalizeHostLoose((string) parse_url($current, PHP_URL_HOST));
            $ips = $host ? Helpers::resolvePublicIps($host) : [];

            if (! $host || $ips === []) {
                return LinkPreviewResult::BLOCKED_HOST;
            }

            $response = $this->request($current, $host, (int) (parse_url($current, PHP_URL_PORT) ?: 443), $ips);

            if (is_string($response)) {
                return $response;
            }

            if (! in_array($response['status'], [301, 302, 303, 307, 308], true)) {
                return ['url' => $current] + $response;
            }

            $next = $response['location'] ? $this->resolve($current, $response['location']) : null;

            if (! $next) {
                return LinkPreviewResult::HTTP_ERROR;
            }

            $current = $next;
        }

        return LinkPreviewResult::HTTP_ERROR;
    }

    /**
     * @param  list<string>  $ips
     * @return array{status: int, type: string|null, cache: string|null, location: string|null, body: string}|string
     */
    protected function request(string $url, string $host, int $port, array $ips): array|string
    {
        $body = '';
        $headers = [];
        $addresses = implode(',', array_map(fn (string $ip) => str_contains($ip, ':') ? '['.$ip.']' : $ip, $ips));

        $curl = curl_init($url);

        if ($curl === false) {
            return LinkPreviewResult::HTTP_ERROR;
        }

        curl_setopt_array($curl, [
            CURLOPT_RESOLVE => [$host.':'.$port.':'.$addresses],
            CURLOPT_PROTOCOLS_STR => 'https',
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => self::CONNECT_TIMEOUT,
            CURLOPT_TIMEOUT => self::TIMEOUT,
            CURLOPT_ENCODING => '',
            CURLOPT_FRESH_CONNECT => true,
            CURLOPT_FORBID_REUSE => true,
            CURLOPT_HTTPHEADER => [
                'User-Agent: '.static::userAgent(),
                'Accept: text/html,application/xhtml+xml;q=0.9,*/*;q=0.1',
            ],
            CURLOPT_HEADERFUNCTION => function ($handle, string $line) use (&$headers): int {
                $parts = explode(':', $line, 2);

                if (count($parts) === 2) {
                    $headers[strtolower(trim($parts[0]))] = trim($parts[1]);
                }

                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => function ($handle, string $chunk) use (&$body): int {
                $room = static::MAX_BYTES - strlen($body);
                $body .= substr($chunk, 0, max(0, $room));

                return strlen($chunk) <= $room ? strlen($chunk) : 0;
            },
        ]);

        curl_exec($curl);

        $errno = curl_errno($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);

        if ($errno !== 0 && ! ($errno === CURLE_WRITE_ERROR && strlen($body) >= static::MAX_BYTES)) {
            return $errno === CURLE_OPERATION_TIMEDOUT ? LinkPreviewResult::TIMEOUT : LinkPreviewResult::HTTP_ERROR;
        }

        return [
            'status' => $status,
            'type' => $headers['content-type'] ?? null,
            'cache' => $headers['cache-control'] ?? null,
            'location' => $headers['location'] ?? null,
            'body' => $body,
        ];
    }

    protected function resolve(string $base, string $location): ?string
    {
        $location = trim($location);

        if ($location === '' || preg_match('/[\x00-\x20\x7f]/', $location)) {
            return null;
        }

        try {
            return (string) preg_replace('~^http://~i', 'https://', (string) BaseUri::from($base)->resolve($location));
        } catch (Throwable) {
            return null;
        }
    }

    protected function maxAge(?string $cacheControl): ?int
    {
        if (! $cacheControl || preg_match('/no-store|no-cache|private/i', $cacheControl)) {
            return null;
        }

        return preg_match('/(?:s-)?max-age=(\d+)/i', $cacheControl, $match) ? (int) $match[1] : null;
    }

    public static function userAgent(): string
    {
        return 'PixelFedBot/1.0.0 (Pixelfed/'.config('pixelfed.version').'; +'.config('app.url').')';
    }
}
