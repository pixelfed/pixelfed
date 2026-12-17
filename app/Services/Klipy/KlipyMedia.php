<?php

namespace App\Services\Klipy;

use App\Jobs\KlipyPipeline\KlipyShareTrigger;
use App\Models\Group;
use App\Models\GroupComment;
use App\Models\GroupMedia;
use App\Models\GroupPost;
use App\Models\Media;
use App\Models\User;

class KlipyMedia
{
    public const REPLIES_ONLY = 'GIFs from KLIPY can only be used in comments, messages, story replies and groups.';

    /**
     * @param  array<string, mixed>  $item
     */
    public static function create(User $user, array $item, ?string $alt = null): Media
    {
        $primary = $item['sources'][0];

        $media = new Media;
        $media->user_id = $user->id;
        $media->profile_id = $user->profile_id;
        $media->media_path = $primary['url'];
        $media->cdn_url = $primary['url'];
        $media->remote_url = self::fallback($item);
        $media->thumbnail_url = self::still($item);
        $media->remote_media = true;
        $media->mime = $primary['mime'];
        $media->is_gifv = self::gifv($item);
        $media->width = $primary['width'] ?: ($item['width'] ?: null);
        $media->height = $primary['height'] ?: ($item['height'] ?: null);
        $media->caption = self::alt($alt, $item);
        $media->version = '3';
        $media->skip_optimize = true;
        $media->processed_at = now();
        $media->provider = KlipyService::PROVIDER;
        $media->provider_data = self::data($item);
        $media->save();

        self::shared($item, (int) $user->profile_id);

        return $media;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    public static function createForGroup(Group $group, GroupPost|GroupComment $parent, array $item, ?string $alt = null): GroupMedia
    {
        $primary = $item['sources'][0];

        $media = new GroupMedia;
        $media->group_id = $group->id;
        $media->profile_id = (int) $parent->profile_id;
        $media->status_id = $parent->id;
        $media->is_comment = (int) ($parent instanceof GroupComment);
        $media->media_path = 'klipy/'.substr(hash('sha256', $primary['url']), 0, 40);
        $media->cdn_url = $primary['url'];
        $media->url = self::fallback($item);
        $media->thumbnail_url = self::still($item);
        $media->mime = $primary['mime'];
        $media->width = $primary['width'] ?: ($item['width'] ?: null);
        $media->height = $primary['height'] ?: ($item['height'] ?: null);
        $media->cw_summary = self::alt($alt, $item);
        $media->order = 1;
        $media->local_user = 1;
        $media->skip_optimize = 1;
        $media->processed_at = now();
        $media->provider = KlipyService::PROVIDER;
        $media->provider_data = self::data($item);
        $media->save();

        self::shared($item, (int) $parent->profile_id);

        return $media;
    }

    public static function is(Media|GroupMedia|null $media): bool
    {
        return $media !== null && $media->provider === KlipyService::PROVIDER;
    }

    public static function type(Media|GroupMedia $media): ?string
    {
        $type = is_array($media->provider_data) ? ($media->provider_data['type'] ?? null) : null;

        return is_string($type) ? $type : null;
    }

    public static function isGifv(Media|GroupMedia $media): bool
    {
        return self::is($media) && self::type($media) === 'gifs' && str_starts_with((string) $media->mime, 'video/');
    }

    /**
     * @return array{url: string, mime: string}|null
     */
    public static function image(GroupMedia|Media $media): ?array
    {
        $sources = is_array($media->provider_data) ? ($media->provider_data['sources'] ?? []) : [];

        foreach (['image/gif', 'image/webp', 'image/png', 'image/jpeg'] as $mime) {
            foreach ($sources as $source) {
                if (is_array($source) && ($source['mime'] ?? null) === $mime && KlipyService::isKlipyUrl($source['url'] ?? null)) {
                    return ['url' => (string) $source['url'], 'mime' => $mime];
                }
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    protected static function gifv(array $item): bool
    {
        return $item['type'] === 'gifs' && str_starts_with($item['sources'][0]['mime'], 'video/');
    }

    /**
     * @param  array<string, mixed>  $item
     */
    protected static function fallback(array $item): ?string
    {
        $primary = $item['sources'][0];
        $video = str_starts_with($primary['mime'], 'video/');

        foreach (array_slice($item['sources'], 1) as $source) {
            if ($video && ! str_starts_with($source['mime'], 'image/')) {
                continue;
            }

            return $source['url'];
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    protected static function still(array $item): string
    {
        $primary = $item['sources'][0];

        if (is_string($item['poster'] ?? null) && in_array($item['type'], ['gifs', 'clips', 'memes'], true)) {
            return $item['poster'];
        }

        if (str_starts_with($primary['mime'], 'image/')) {
            return $primary['url'];
        }

        return self::fallback($item) ?? $primary['url'];
    }

    /**
     * @param  array<string, mixed>  $item
     */
    protected static function alt(?string $alt, array $item): ?string
    {
        $text = trim(strip_tags((string) ($alt ?? '')));
        $text = $text !== '' ? $text : (string) $item['title'];
        $max = (int) config_cache('pixelfed.max_altext_length');

        return $text !== '' ? mb_substr($text, 0, $max > 0 ? $max : 1000) : null;
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    protected static function data(array $item): array
    {
        return [
            'type' => $item['type'],
            'id' => $item['id'],
            'slug' => $item['slug'],
            'poster' => $item['poster'] ?? null,
            'sources' => $item['sources'],
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     */
    protected static function shared(array $item, int $profileId): void
    {
        KlipyShareTrigger::dispatch($item['type'], $item['slug'], KlipyService::customerId($profileId))->onQueue('low');
    }
}
