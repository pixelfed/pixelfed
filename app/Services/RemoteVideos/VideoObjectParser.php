<?php

namespace App\Services\RemoteVideos;

use App\Models\RemoteVideo;
use Illuminate\Support\Str;
use League\CommonMark\Extension\Autolink\AutolinkExtension;

class VideoObjectParser
{
    public const TITLE_MAX = 255;

    public const DESCRIPTION_MAX = 5000;

    public const URL_MAX = 2048;

    public const PREFERRED_THUMBNAIL_WIDTH = 560;

    public const LIVE_ENDED = 5;

    public static function isVideo(mixed $object): bool
    {
        if (! is_array($object)) {
            return false;
        }

        $types = array_filter((array) ($object['type'] ?? []), 'is_string');

        return in_array('Video', $types, true);
    }

    public static function isPeerTube(array $object): bool
    {
        if (self::contextMentions($object['@context'] ?? null, 'joinpeertube.org')) {
            return true;
        }

        return is_string($object['uuid'] ?? null) && array_key_exists('commentsPolicy', $object);
    }

    public static function parse(array $object): ?array
    {
        if (! self::isVideo($object)) {
            return null;
        }

        $id = self::url($object['id'] ?? null);

        if ($id === null) {
            return null;
        }

        $host = self::host($id);
        $author = self::actor($object['attributedTo'] ?? null, 'Person');

        if ($author === null || self::host($author) !== $host) {
            return null;
        }

        $channel = self::actor($object['attributedTo'] ?? null, 'Group')
            ?? self::url(is_string($object['audience'] ?? null) ? $object['audience'] : null);

        if ($channel !== null && (self::host($channel) !== $host || $channel === $author)) {
            $channel = null;
        }

        $title = self::title($object['name'] ?? null);
        $published = $object['published'] ?? null;

        if ($title === '' || ! is_string($published) || $published === '') {
            return null;
        }

        $peertube = self::isPeerTube($object);

        return [
            'id' => $id,
            'author' => $author,
            'channel' => $channel,
            'provider' => $peertube ? RemoteVideo::PROVIDER_PEERTUBE : 'video',
            'title' => $title,
            'watch_url' => self::watchUrl($object['url'] ?? null, $host) ?? $id,
            'embed_url' => self::embedUrl($object, $id, $peertube),
            'thumbnail' => self::thumbnail($object['icon'] ?? null),
            'aspect_ratio' => self::aspectRatio($object['aspectRatio'] ?? null),
            'duration' => self::duration($object['duration'] ?? null),
            'is_live' => self::live($object),
            'views' => self::count($object['views'] ?? null),
            'comments_policy' => self::commentsPolicy($object),
            'description' => self::description($object),
            'sensitive' => (bool) ($object['sensitive'] ?? false),
            'summary' => is_string($object['summary'] ?? null) ? trim($object['summary']) : null,
            'published' => $published,
        ];
    }

    public static function url(mixed $value): ?string
    {
        if (! is_string($value) || $value === '' || strlen($value) > self::URL_MAX) {
            return null;
        }

        $scheme = strtolower((string) parse_url($value, PHP_URL_SCHEME));

        if (! in_array($scheme, ['http', 'https'], true) || self::host($value) === null) {
            return null;
        }

        if (parse_url($value, PHP_URL_USER) !== null || parse_url($value, PHP_URL_PASS) !== null) {
            return null;
        }

        return $value;
    }

    public static function host(?string $url): ?string
    {
        $host = is_string($url) ? parse_url($url, PHP_URL_HOST) : null;

        return is_string($host) && $host !== '' ? strtolower($host) : null;
    }

    public static function actor(mixed $value, string $type): ?string
    {
        if (is_string($value)) {
            return $type === 'Person' ? self::url($value) : null;
        }

        if (! is_array($value)) {
            return null;
        }

        if (! array_is_list($value)) {
            $value = [$value];
        }

        $loose = null;

        foreach ($value as $item) {
            if (is_string($item)) {
                $loose ??= self::url($item);

                continue;
            }

            if (! is_array($item)) {
                continue;
            }

            $types = array_filter((array) ($item['type'] ?? []), 'is_string');

            if (in_array($type, $types, true)) {
                $url = self::url($item['id'] ?? null);

                if ($url !== null) {
                    return $url;
                }
            }
        }

        return $type === 'Person' ? $loose : null;
    }

    public static function title(mixed $value): string
    {
        if (! is_string($value)) {
            return '';
        }

        $title = trim((string) preg_replace('/\s+/u', ' ', strip_tags($value)));

        return mb_substr($title, 0, self::TITLE_MAX);
    }

    public static function watchUrl(mixed $value, ?string $host): ?string
    {
        if (is_string($value)) {
            $url = self::url($value);

            return $url !== null && self::host($url) === $host ? $url : null;
        }

        if (! is_array($value)) {
            return null;
        }

        if (! array_is_list($value)) {
            $value = [$value];
        }

        foreach ($value as $item) {
            if (! is_array($item) || ($item['mediaType'] ?? null) !== 'text/html') {
                continue;
            }

            $url = self::url($item['href'] ?? null);

            if ($url !== null && self::host($url) === $host) {
                return $url;
            }
        }

        return null;
    }

    public static function embedUrl(array $object, string $id, bool $peertube): ?string
    {
        if (array_key_exists('embedUrl', $object)) {
            $url = self::url($object['embedUrl']);

            if ($url === null || self::host($url) !== self::host($id)) {
                return null;
            }

            $path = (string) parse_url($url, PHP_URL_PATH);

            return $peertube && ! str_starts_with($path, '/videos/embed/') ? null : $url;
        }

        $uuid = $object['uuid'] ?? null;

        if (! $peertube || ! is_string($uuid) || ! preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $uuid)) {
            return null;
        }

        return self::origin($id).'/videos/embed/'.strtolower($uuid);
    }

    public static function origin(string $url): string
    {
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $port = parse_url($url, PHP_URL_PORT);

        return $scheme.'://'.self::host($url).($port ? ':'.$port : '');
    }

    public static function thumbnail(mixed $value): ?array
    {
        if (is_array($value) && ! array_is_list($value)) {
            $value = [$value];
        }

        if (! is_array($value)) {
            return null;
        }

        $images = [];

        foreach ($value as $item) {
            if (! is_array($item)) {
                continue;
            }

            $url = self::url($item['url'] ?? $item['href'] ?? null);
            $type = $item['mediaType'] ?? null;

            if ($url === null || (is_string($type) && ! str_starts_with($type, 'image/'))) {
                continue;
            }

            $images[] = [
                'url' => $url,
                'width' => self::dimension($item['width'] ?? null),
                'height' => self::dimension($item['height'] ?? null),
            ];
        }

        if ($images === []) {
            return null;
        }

        usort($images, fn (array $a, array $b) => ($a['width'] ?? 0) <=> ($b['width'] ?? 0));

        foreach ($images as $image) {
            if (($image['width'] ?? 0) >= self::PREFERRED_THUMBNAIL_WIDTH) {
                return $image;
            }
        }

        return $images[count($images) - 1];
    }

    public static function dimension(mixed $value): ?int
    {
        if (! is_int($value) && ! (is_string($value) && ctype_digit($value))) {
            return null;
        }

        $value = (int) $value;

        return $value > 0 && $value <= 10000 ? $value : null;
    }

    public static function aspectRatio(mixed $value): ?float
    {
        if (! is_int($value) && ! is_float($value)) {
            return null;
        }

        $value = (float) $value;

        return $value >= 0.2 && $value <= 5 ? round($value, 4) : null;
    }

    public static function duration(mixed $value): ?int
    {
        if (! is_string($value) || ! preg_match('/^P(?:(\d+)D)?(?:T(?:(\d+)H)?(?:(\d+)M)?(?:(\d+(?:\.\d+)?)S)?)?$/', $value, $match)) {
            return null;
        }

        if ($value === 'P' || $value === 'PT') {
            return null;
        }

        $seconds = ((int) ($match[1] ?? 0)) * 86400
            + ((int) ($match[2] ?? 0)) * 3600
            + ((int) ($match[3] ?? 0)) * 60
            + (int) floor((float) ($match[4] ?? 0));

        return $seconds <= 4294967295 ? $seconds : null;
    }

    public static function live(array $object): bool
    {
        if (($object['isLiveBroadcast'] ?? false) !== true) {
            return false;
        }

        $state = $object['state'] ?? null;

        return ! (is_int($state) && $state === self::LIVE_ENDED);
    }

    public static function count(mixed $value): int
    {
        if (is_int($value) && $value >= 0) {
            return $value;
        }

        return is_string($value) && ctype_digit($value) && strlen($value) < 19 ? (int) $value : 0;
    }

    public static function commentsPolicy(array $object): int
    {
        $policy = $object['commentsPolicy'] ?? null;

        if (is_string($policy) && ctype_digit($policy)) {
            $policy = (int) $policy;
        }

        if (in_array($policy, [RemoteVideo::COMMENTS_OPEN, RemoteVideo::COMMENTS_OFF, RemoteVideo::COMMENTS_APPROVAL], true)) {
            return $policy;
        }

        return ($object['commentsEnabled'] ?? null) === false ? RemoteVideo::COMMENTS_OFF : RemoteVideo::COMMENTS_OPEN;
    }

    public static function description(array $object): string
    {
        $content = $object['content'] ?? null;

        if (! is_string($content) || trim($content) === '') {
            return '';
        }

        $content = mb_substr($content, 0, self::DESCRIPTION_MAX);

        if (($object['mediaType'] ?? null) !== 'text/markdown') {
            return $content;
        }

        return self::markdown($content);
    }

    public static function markdown(string $content, array $options = []): string
    {
        return trim(Str::markdown($content, $options + [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 10,
        ], [new AutolinkExtension]));
    }

    public static function contextMentions(mixed $context, string $needle): bool
    {
        if (is_string($context)) {
            return str_contains($context, $needle);
        }

        if (! is_array($context)) {
            return false;
        }

        foreach ($context as $value) {
            if (self::contextMentions($value, $needle)) {
                return true;
            }
        }

        return false;
    }
}
