<?php

namespace App\Services;

use App\Models\CustomEmoji;
use App\Models\CustomEmojiCategory;
use App\Util\ActivityPub\Helpers;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class CustomEmojiService
{
    /**
     * Allowed image mime types for imported custom emoji.
     */
    public const ALLOWED_MIME_TYPES = [
        'image/jpeg',
        'image/jpg',
        'image/png',
        'image/gif',
        'image/webp',
    ];

    public const TAG_LIMIT = 20;

    /**
     * @param  array<string, mixed>  $object
     * @return array<int, string>
     */
    public static function emojiTagIds(array $object): array
    {
        $tags = $object['tag'] ?? [];

        if (is_array($tags) && isset($tags['type'])) {
            $tags = [$tags];
        }

        if (! is_array($tags)) {
            return [];
        }

        return collect($tags)
            ->filter(fn ($tag) => is_array($tag)
                && ($tag['type'] ?? null) === 'Emoji'
                && is_string($tag['id'] ?? null)
                && is_string($tag['name'] ?? null)
                && isset($tag['icon']))
            ->pluck('id')
            ->unique()
            ->take(self::TAG_LIMIT)
            ->values()
            ->all();
    }

    public static function get($shortcode)
    {
        if ((bool) config_cache('federation.custom_emoji.enabled') === false) {
            return;
        }

        return CustomEmoji::whereShortcode($shortcode)->first();
    }

    public static function import($url, $id = false)
    {
        if ((bool) config_cache('federation.custom_emoji.enabled') === false) {
            return;
        }

        $url = Helpers::validateUrl($url);
        if ($url == false) {
            return;
        }

        $emoji = CustomEmoji::whereUri($url)->first();
        if ($emoji) {
            return;
        }

        // SSRF-hardened JSON fetch: resolve + pin the host to a validated
        // public IP and refuse redirects so the emoji-document request cannot
        // be steered into internal addresses.
        $host = parse_url($url, PHP_URL_HOST);
        $port = parse_url($url, PHP_URL_PORT) ?: 443;
        $ips = $host ? Helpers::resolvePublicIps($host) : [];
        if ($ips === []) {
            return;
        }

        try {
            $res = Http::acceptJson()
                ->withOptions([
                    'allow_redirects' => false,
                    'protocols' => ['https'],
                    'curl' => [
                        CURLOPT_RESOLVE => [
                            $host.':'.((int) $port).':'.implode(',', array_map(
                                fn ($ip) => str_contains($ip, ':') ? '['.$ip.']' : $ip,
                                $ips
                            )),
                        ],
                        CURLOPT_FRESH_CONNECT => true,
                        CURLOPT_FORBID_REUSE => true,
                    ],
                ])
                ->timeout(15)
                ->connectTimeout(5)
                ->get($url);
        } catch (RequestException|\Exception) {
            return;
        }

        if ($res->successful()) {
            $json = $res->json();

            if (
                ! $json ||
                ! isset($json['id']) ||
                ! isset($json['type']) ||
                $json['type'] !== 'Emoji' ||
                ! isset($json['icon']) ||
                ! isset($json['icon']['mediaType']) ||
                ! isset($json['icon']['url']) ||
                ! isset($json['icon']['type']) ||
                $json['icon']['type'] !== 'Image' ||
                ! in_array($json['icon']['mediaType'], self::ALLOWED_MIME_TYPES, true)
            ) {
                return;
            }

            if (Helpers::validateUrl($json['icon']['url']) == false) {
                return;
            }

            $shrink = CustomEmojiStorageService::shrinkRemote();
            $limit = CustomEmojiStorageService::limit();
            $max = $shrink ? CustomEmojiStorageService::ceiling() : $limit;

            if (! self::headCheck($json['icon']['url'], $max)) {
                return;
            }

            // The (shortcode, domain) collision key is derived from the
            // document's declared id, so its host must match the URL we
            // actually fetched. Otherwise a peer could serve a document from
            // its own host declaring a victim (shortcode, host) and hijack /
            // clobber the victim's cached emoji. Host-only (not byte equality)
            // so a legit id whose path differs from the fetch URL still passes.
            if (strcasecmp((string) parse_url($json['id'], PHP_URL_HOST), (string) parse_url($url, PHP_URL_HOST)) !== 0) {
                return;
            }

            try {
                // SSRF-hardened: validated URL, resolved+pinned public IP,
                // no internal redirects, size-capped.
                $body = SecureMediaFetchService::get($json['icon']['url'], $max);
            } catch (\Exception) {
                return;
            }

            if (! is_string($body) || $body === '' || strlen($body) > $max) {
                return;
            }

            $file = CustomEmojiStorageService::prepare($body, $shrink, null, true);

            if (! is_array($file) || strlen($file['bytes']) > $limit) {
                return;
            }

            $domain = strtolower((string) parse_url($json['id'], PHP_URL_HOST));
            $emoji = CustomEmoji::updateOrCreate([
                'shortcode' => $json['name'],
                'domain' => $domain,
            ], [
                'uri' => $json['id'],
                'image_remote_url' => $json['icon']['url'],
            ]);

            if (! CustomEmojiStorageService::store($emoji, $file)) {
                if ($emoji->wasRecentlyCreated) {
                    $emoji->delete();
                }

                return;
            }

            CustomEmoji::forget((string) $json['name'], $domain);
            if ($id) {
                StatusService::del($id);
            }

            return;
        }
    }

    public static function headCheck($url, ?int $max = null)
    {
        $maxSize = $max ?? CustomEmojiStorageService::ceiling();
        // SSRF-hardened HEAD: validated URL, resolved+pinned public IP, no
        // internal redirects.
        $head = SecureMediaFetchService::head($url, $maxSize > 0 ? $maxSize : null);

        if (! $head) {
            return false;
        }

        if (! in_array($head['mime'], self::ALLOWED_MIME_TYPES, true)) {
            return false;
        }

        return $maxSize <= 0 || $head['length'] <= $maxSize;
    }

    /**
     * Re-download a remote custom emoji's media from its origin
     * (image_remote_url) and store it where new emoji are stored.
     *
     * Used by admin:resyncemoji to repair emoji whose local file is missing
     * or corrupt. Only emoji with an origin URL can be resynced.
     *
     * @return string one of: resynced|skipped|failed
     */
    public static function resync(CustomEmoji $emoji): string
    {
        if ((bool) config_cache('federation.custom_emoji.enabled') === false) {
            return 'skipped';
        }

        // Only remote emoji have an origin URL to re-fetch from.
        if (empty($emoji->image_remote_url)) {
            return 'skipped';
        }

        $url = Helpers::validateUrl($emoji->image_remote_url);
        if ($url == false) {
            return 'skipped';
        }

        $shrink = CustomEmojiStorageService::shrinkRemote();
        $max = $shrink ? CustomEmojiStorageService::ceiling() : CustomEmojiStorageService::limit();

        if (! self::headCheck($url, $max)) {
            return 'failed';
        }

        try {
            $body = SecureMediaFetchService::get($url, $max);
        } catch (\Throwable) {
            return 'failed';
        }

        if (! is_string($body) || $body === '') {
            return 'failed';
        }

        $file = CustomEmojiStorageService::prepare($body, $shrink, null, $emoji->uri !== null || CustomEmojiStorageService::webpLocal());

        if (! is_array($file) || ! CustomEmojiStorageService::store($emoji, $file)) {
            return 'failed';
        }

        return 'resynced';
    }

    public static function all()
    {
        return Cache::rememberForever('pf:custom_emoji', function () {
            $pgsql = db_is_pgsql();

            $categories = CustomEmojiCategory::query()->pluck('name', 'id');

            return CustomEmoji::when(! $pgsql, function ($q, $pgsql) {
                return $q->groupBy('shortcode');
            })
                ->whereNull('uri')
                ->get()
                ->map(function ($emojo) use ($categories) {
                    $url = CustomEmojiStorageService::url($emojo->disk, $emojo->media_path);

                    return [
                        'shortcode' => str_replace(':', '', $emojo->shortcode),
                        'url' => $url,
                        'static_url' => $url,
                        'visible_in_picker' => $emojo->disabled == false,
                        'category' => $emojo->category_id ? ($categories[$emojo->category_id] ?? null) : null,
                    ];
                })
                ->when($pgsql, function ($collection) {
                    return $collection->unique('shortcode');
                })
                ->toJson(JSON_UNESCAPED_SLASHES);
        });
    }
}
