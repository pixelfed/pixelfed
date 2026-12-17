<?php

namespace App\Services\Klipy;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class KlipyService
{
    public const PROVIDER = 'klipy';

    public const TYPES = ['gifs', 'stickers', 'memes', 'clips'];

    public const PER_PAGE = 24;

    public const MAX_SOURCES = 6;

    private const SEGMENTS = [
        'gifs' => 'gifs',
        'stickers' => 'stickers',
        'memes' => 'static-memes',
        'clips' => 'clips',
    ];

    private const SIZES = ['md', 'hd', 'sm', 'xs'];

    private const PREVIEW_SIZES = ['sm', 'xs', 'md', 'hd'];

    private const FORMATS = [
        'gifs' => ['mp4', 'webm', 'webp', 'gif'],
        'stickers' => ['webp', 'gif', 'png'],
        'memes' => ['webp', 'jpg', 'png', 'gif'],
        'clips' => ['mp4', 'webm', 'webp', 'gif'],
    ];

    private const PREVIEW_FORMATS = [
        'gifs' => ['webp', 'gif', 'jpg'],
        'stickers' => ['webp', 'gif', 'png'],
        'memes' => ['webp', 'jpg', 'png', 'gif'],
        'clips' => ['webp', 'gif', 'jpg', 'png'],
    ];

    private const MIMES = [
        'mp4' => 'video/mp4',
        'webm' => 'video/webm',
        'webp' => 'image/webp',
        'gif' => 'image/gif',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
    ];

    public static function enabled(): bool
    {
        return (bool) config_cache('klipy.enabled') && self::apiKey() !== null;
    }

    public static function apiKey(): ?string
    {
        $key = config_cache('klipy.api_key');

        return is_string($key) && trim($key) !== '' ? trim($key) : null;
    }

    public static function isKlipyUrl(mixed $url): bool
    {
        if (! is_string($url) || $url === '') {
            return false;
        }

        $parts = parse_url($url);

        if (! is_array($parts) || ($parts['scheme'] ?? null) !== 'https' || empty($parts['host']) || isset($parts['user']) || isset($parts['port'])) {
            return false;
        }

        $host = rtrim(strtolower($parts['host']), '.');

        return $host === 'klipy.com' || str_ends_with($host, '.klipy.com');
    }

    public static function customerId(int|string $profileId): string
    {
        return substr(hash_hmac('sha256', 'klipy:'.$profileId, (string) config('app.key')), 0, 32);
    }

    /**
     * @return array{items: list<array<string, mixed>>, page: int, has_next: bool}
     */
    public static function trending(string $type, int $page, int|string $profileId): array
    {
        return self::page($type, 'trending', [
            'page' => $page,
            'per_page' => self::PER_PAGE,
            'customer_id' => self::customerId($profileId),
        ]);
    }

    /**
     * @return array{items: list<array<string, mixed>>, page: int, has_next: bool}
     */
    public static function search(string $type, string $query, int $page, int|string $profileId): array
    {
        return self::page($type, 'search', [
            'q' => $query,
            'page' => $page,
            'per_page' => self::PER_PAGE,
            'customer_id' => self::customerId($profileId),
        ]);
    }

    public static function share(string $type, string $slug, string $customerId): void
    {
        $key = self::apiKey();

        if ($key === null || ! isset(self::SEGMENTS[$type])) {
            return;
        }

        Http::timeout((int) ceil((float) config('klipy.timeout', 6)))
            ->acceptJson()
            ->asJson()
            ->post(self::url($key, self::SEGMENTS[$type].'/share/'.rawurlencode($slug)), ['customer_id' => $customerId])
            ->throwIf(fn ($response) => $response->serverError());
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array{items: list<array<string, mixed>>, page: int, has_next: bool}
     *
     * @throws KlipyException
     */
    protected static function page(string $type, string $endpoint, array $query): array
    {
        $key = self::apiKey();

        if ($key === null || ! isset(self::SEGMENTS[$type])) {
            throw new KlipyException('GIFs are not available right now.');
        }

        $locale = config('klipy.locale');

        if (is_string($locale) && $locale !== '') {
            $query['locale'] = $locale;
        }

        try {
            $response = Http::timeout((int) ceil((float) config('klipy.timeout', 6)))
                ->acceptJson()
                ->get(self::url($key, self::SEGMENTS[$type].'/'.$endpoint), $query)
                ->throw();
        } catch (ConnectionException|RequestException) {
            throw new KlipyException('KLIPY could not be reached. Try again in a moment.');
        }

        $data = $response->json('data');
        $data = is_array($data) ? $data : [];
        $rows = is_array($data['data'] ?? null) ? $data['data'] : [];
        $items = [];

        foreach ($rows as $row) {
            $item = is_array($row) ? self::normalize($row, $type) : null;

            if ($item !== null) {
                $items[] = $item;
            }
        }

        return [
            'items' => $items,
            'page' => (int) ($data['current_page'] ?? $query['page'] ?? 1),
            'has_next' => (bool) ($data['has_next'] ?? false),
        ];
    }

    protected static function url(string $key, string $path): string
    {
        return rtrim((string) config('klipy.base_url', 'https://api.klipy.com/api/v1'), '/').'/'.rawurlencode($key).'/'.$path;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>|null
     */
    public static function normalize(array $row, string $type): ?array
    {
        if (($row['type'] ?? null) === 'ad' || ! empty($row['is_ad'])) {
            return null;
        }

        $slug = $row['slug'] ?? null;

        if (! is_string($slug) || $slug === '' || strlen($slug) > 200) {
            return null;
        }

        $files = self::files($row);
        $sources = [];

        foreach (self::FORMATS[$type] as $format) {
            $file = self::pick($files, $format, self::SIZES);

            if ($file !== null) {
                $sources[] = $file;
            }
        }

        $preview = null;

        foreach (self::PREVIEW_FORMATS[$type] as $format) {
            $preview = self::pick($files, $format, self::PREVIEW_SIZES);

            if ($preview !== null) {
                break;
            }
        }

        if ($sources === [] || $preview === null) {
            return null;
        }

        $poster = self::pick($files, 'jpg', self::SIZES) ?? self::pick($files, 'png', self::SIZES);

        $item = [
            'type' => $type,
            'id' => (string) ($row['id'] ?? $slug),
            'slug' => $slug,
            'title' => self::title($row['title'] ?? null),
            'width' => $sources[0]['width'],
            'height' => $sources[0]['height'],
            'preview' => ['url' => $preview['url'], 'width' => $preview['width'], 'height' => $preview['height']],
            'poster' => $poster['url'] ?? null,
            'sources' => array_slice($sources, 0, self::MAX_SOURCES),
        ];

        $item['signature'] = self::sign($item);

        return $item;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function requested(Request $request, string $field = 'klipy'): ?array
    {
        $value = $request->input($field);

        if ($value === null || $value === '') {
            return null;
        }

        abort_unless(self::enabled(), 422, 'GIFs are turned off on this server.');

        if (is_string($value)) {
            $value = strlen($value) <= 16000 ? json_decode($value, true) : null;
        }

        $item = is_array($value) ? self::verify($value) : null;

        abort_if($item === null, 422, 'That GIF could not be added. Pick it again.');

        return $item;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>|null
     */
    public static function verify(array $input): ?array
    {
        $type = $input['type'] ?? null;
        $slug = $input['slug'] ?? null;
        $signature = $input['signature'] ?? null;
        $sources = $input['sources'] ?? null;

        if (! in_array($type, self::TYPES, true) || ! is_string($slug) || $slug === '' || ! is_string($signature) || ! is_array($sources)) {
            return null;
        }

        $clean = [];

        foreach (array_slice(array_values($sources), 0, self::MAX_SOURCES) as $source) {
            if (! is_array($source) || ! self::isKlipyUrl($source['url'] ?? null)) {
                return null;
            }

            $mime = self::mimeFor((string) $source['url']);

            if ($mime === null) {
                return null;
            }

            $clean[] = [
                'url' => (string) $source['url'],
                'mime' => $mime,
                'width' => max(0, (int) ($source['width'] ?? 0)),
                'height' => max(0, (int) ($source['height'] ?? 0)),
            ];
        }

        $poster = $input['poster'] ?? null;

        if ($clean === [] || ($poster !== null && (! self::isKlipyUrl($poster) || self::mimeFor((string) $poster) === null))) {
            return null;
        }

        $item = [
            'type' => $type,
            'id' => (string) ($input['id'] ?? $slug),
            'slug' => $slug,
            'title' => self::title($input['title'] ?? null),
            'width' => max(0, (int) ($input['width'] ?? 0)),
            'height' => max(0, (int) ($input['height'] ?? 0)),
            'poster' => $poster,
            'sources' => $clean,
        ];

        return hash_equals(self::sign($item), $signature) ? $item : null;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    public static function sign(array $item): string
    {
        $canonical = [
            (string) $item['type'],
            (string) $item['id'],
            (string) $item['slug'],
            (int) $item['width'],
            (int) $item['height'],
            $item['poster'] ?? null,
            array_map(fn (array $source) => [(string) $source['url'], (string) $source['mime'], (int) $source['width'], (int) $source['height']], $item['sources']),
        ];

        return hash_hmac('sha256', 'klipy-item:'.json_encode($canonical, JSON_UNESCAPED_SLASHES), (string) config('app.key'));
    }

    public static function mimeFor(string $url): ?string
    {
        $extension = strtolower(pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION));

        return self::MIMES[$extension] ?? null;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, array<string, array{url: string, width: int, height: int}>>
     */
    protected static function files(array $row): array
    {
        $file = is_array($row['file'] ?? null) ? $row['file'] : [];
        $meta = is_array($row['file_meta'] ?? null) ? $row['file_meta'] : [];
        $out = [];

        foreach ($file as $size => $bucket) {
            if (is_string($bucket)) {
                $dims = is_array($meta[$size] ?? null) ? $meta[$size] : [];
                $entry = self::entry(['url' => $bucket, 'width' => $dims['width'] ?? $row['width'] ?? 0, 'height' => $dims['height'] ?? $row['height'] ?? 0]);

                if ($entry !== null) {
                    $out['*'][(string) $size] = $entry;
                }

                continue;
            }

            if (! is_array($bucket)) {
                continue;
            }

            foreach ($bucket as $format => $data) {
                $entry = is_array($data) ? self::entry($data) : null;

                if ($entry !== null) {
                    $out[(string) $size][(string) $format] = $entry;
                }
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{url: string, width: int, height: int}|null
     */
    protected static function entry(array $data): ?array
    {
        $url = $data['url'] ?? null;

        if (! self::isKlipyUrl($url) || self::mimeFor((string) $url) === null) {
            return null;
        }

        return ['url' => (string) $url, 'width' => (int) ($data['width'] ?? 0), 'height' => (int) ($data['height'] ?? 0)];
    }

    /**
     * @param  array<string, array<string, array{url: string, width: int, height: int}>>  $files
     * @param  list<string>  $sizes
     * @return array{url: string, mime: string, width: int, height: int}|null
     */
    protected static function pick(array $files, string $format, array $sizes): ?array
    {
        foreach (['*', ...$sizes] as $size) {
            $entry = $files[$size][$format] ?? null;

            if ($entry !== null && self::mimeFor($entry['url']) === self::MIMES[$format]) {
                return ['url' => $entry['url'], 'mime' => self::MIMES[$format], 'width' => $entry['width'], 'height' => $entry['height']];
            }
        }

        return null;
    }

    protected static function title(mixed $title): string
    {
        $text = is_string($title) ? trim((string) preg_replace('/\s+/u', ' ', strip_tags($title))) : '';

        return mb_substr($text, 0, 200);
    }
}
