<?php

namespace App\Services\Groups;

use App\Federation\Handlers\GroupContentHandler;
use App\Jobs\GroupsPipeline\GroupImageCopyPipeline;
use App\Models\Group;
use App\Models\GroupImageCopy;
use App\Models\GroupMedia;
use App\Models\GroupMember;
use App\Models\GroupPost;
use App\Services\GroupService;
use App\Services\SecureMediaFetchService;
use App\Util\Media\ImageDriverManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Encoders\WebpEncoder;
use Throwable;

class GroupImageCopyService
{
    const STORAGES = ['off', 'local', 'cloud'];

    const KINDS = ['avatar', 'header', 'photo', 'link'];

    const KEEP_DAYS = [0, 30, 90, 365];

    const EXPIRING = ['photo', 'link'];

    const TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

    const STATS_KEY = 'pf:groups:images:stats';

    const STATE_KEY = 'pf:groups:images:state';

    const RETRY_HOURS = 24;

    const MAX_FRAMES = 300;

    public static function storage(): string
    {
        $value = config_cache('groups.images.storage');

        if (is_string($value) && in_array($value, self::STORAGES, true)) {
            return $value;
        }

        return config('media.storage.remote.cloud') && self::cloudReady() ? 'cloud' : 'off';
    }

    public static function cloudReady(): bool
    {
        return (bool) config_cache('pixelfed.cloud_storage');
    }

    public static function keepDays(): int
    {
        $days = (int) config_cache('groups.images.keep_days');

        return in_array($days, self::KEEP_DAYS, true) ? $days : 90;
    }

    /**
     * @return array{avatars: bool, photos: bool, links: bool}
     */
    public static function switches(): array
    {
        return [
            'avatars' => (bool) config_cache('groups.images.avatars'),
            'photos' => (bool) config_cache('groups.images.photos'),
            'links' => (bool) config_cache('groups.images.links'),
        ];
    }

    public static function active(): bool
    {
        $storage = self::storage();

        return $storage === 'local' || ($storage === 'cloud' && self::cloudReady());
    }

    public static function enabled(string $kind): bool
    {
        if (! self::active()) {
            return false;
        }

        $switches = self::switches();

        return match ($kind) {
            'avatar', 'header' => $switches['avatars'],
            'photo' => $switches['photos'],
            'link' => $switches['links'],
            default => false,
        };
    }

    public static function diskName(): string
    {
        return self::storage() === 'cloud' ? (string) config('filesystems.cloud') : (string) config('filesystems.default');
    }

    public static function queue(string $kind, int $groupId, int $itemId = 0): void
    {
        if (self::enabled($kind)) {
            GroupImageCopyPipeline::dispatch($kind, $groupId, $itemId)->onQueue('groups');
        }
    }

    public static function queueGroup(Group $group): void
    {
        if ($group->local || ! self::enabled('avatar') || ! self::hasLocalMembers((int) $group->id)) {
            return;
        }

        $metadata = is_array($group->metadata) ? $group->metadata : [];

        foreach (['avatar', 'header'] as $kind) {
            if (is_string($metadata[$kind]['url'] ?? null) && ! is_string($metadata[$kind]['copy'] ?? null)) {
                self::queue($kind, (int) $group->id);
            }
        }
    }

    public static function queueLink(Group $group, GroupPost $post): void
    {
        if (! $group->local && is_string(self::linkImage($post))) {
            self::queue('link', (int) $group->id, (int) $post->id);
        }
    }

    public static function hasLocalMembers(int $groupId): bool
    {
        return GroupMember::query()
            ->where('group_id', $groupId)
            ->where('local_profile', true)
            ->where('join_request', false)
            ->exists();
    }

    public static function copy(string $kind, int $groupId, int $itemId = 0): ?GroupImageCopy
    {
        if (! in_array($kind, self::KINDS, true) || ! self::enabled($kind) || ! GroupFederationService::remote()) {
            return null;
        }

        $group = Group::query()->whereKey($groupId)->where('local', false)->whereNull('status')->first();

        if (! $group || (in_array($kind, ['avatar', 'header'], true) && ! self::hasLocalMembers($groupId))) {
            return null;
        }

        $source = self::source($kind, $group, $itemId);

        if ($source === null) {
            return null;
        }

        $existing = GroupImageCopy::query()->where('group_id', $groupId)->where('kind', $kind)->where('item_id', $itemId)->first();

        if ($existing && $existing->source_url === $source) {
            if (! $existing->failed) {
                self::apply($existing, $group, $source);

                return $existing;
            }

            if ($existing->updated_at && $existing->updated_at->gt(now()->subHours(self::RETRY_HOURS))) {
                return null;
            }
        }

        $stored = self::store($kind, $source, $groupId);
        $copy = $existing ?? new GroupImageCopy;

        if ($existing && $existing->path) {
            self::deleteFile($existing);
        }

        $copy->group_id = $groupId;
        $copy->kind = $kind;
        $copy->item_id = $itemId;
        $copy->source_url = mb_substr($source, 0, 2048);
        $copy->disk = $stored['disk'] ?? null;
        $copy->path = $stored['path'] ?? null;
        $copy->url = $stored['url'] ?? null;
        $copy->size = (int) ($stored['size'] ?? 0);
        $copy->failed = $stored === null;

        if ($existing) {
            $copy->created_at = now();
            $copy->updated_at = now();
        }

        $copy->save();

        if ($stored !== null) {
            self::apply($copy, $group, $source, $stored['width'], $stored['height']);
        } else {
            self::restore($copy);
        }

        Cache::forget(self::STATS_KEY);

        return $copy;
    }

    public static function source(string $kind, Group $group, int $itemId): ?string
    {
        $url = match ($kind) {
            'avatar', 'header' => (is_array($group->metadata) ? $group->metadata : [])[$kind]['url'] ?? null,
            'photo' => GroupMedia::query()->whereKey($itemId)->where('group_id', $group->id)->where('local_user', false)->value('url'),
            'link' => ($post = GroupPost::query()->whereKey($itemId)->where('group_id', $group->id)->first()) ? self::linkImage($post) : null,
            default => null,
        };

        return is_string($url) && str_starts_with(strtolower($url), 'https://') ? $url : null;
    }

    public static function linkImage(GroupPost $post): ?string
    {
        $image = GroupContentHandler::metadata($post)['link']['image'] ?? null;

        return is_string($image) && $image !== '' ? $image : null;
    }

    /**
     * @return array{disk: string, path: string, url: string, size: int, width: int, height: int}|null
     */
    public static function store(string $kind, string $source, int $groupId): ?array
    {
        $max = max(1, (int) config_cache('pixelfed.max_photo_size')) * 1000;
        $head = SecureMediaFetchService::head($source, $max);

        if (! is_array($head)) {
            return self::skip($kind, $source, 'HEAD request failed or was refused', ['max_bytes' => $max]);
        }

        if (! in_array($head['mime'], self::TYPES, true)) {
            return self::skip($kind, $source, 'Unsupported type', ['mime' => $head['mime']]);
        }

        if ($head['length'] > $max) {
            return self::skip($kind, $source, 'Too large', ['bytes' => $head['length'], 'max_bytes' => $max]);
        }

        $data = SecureMediaFetchService::get($source, $max, $head['length'] ?: null);

        if (! is_string($data) || $data === '') {
            return self::skip($kind, $source, 'Download failed', ['max_bytes' => $max]);
        }

        if (strlen($data) > $max) {
            return self::skip($kind, $source, 'Too large', ['bytes' => strlen($data), 'max_bytes' => $max]);
        }

        $encoded = self::encode($kind, $data, $source);

        if ($encoded === null) {
            return null;
        }

        $name = self::diskName();
        $disk = Storage::disk($name);
        $path = 'public/g/remote/'.$groupId.'/'.$kind.'/'.Str::random(40).'.webp';

        try {
            if (! $disk->put($path, $encoded['bytes'], 'public')) {
                return self::skip($kind, $source, 'Storage write failed', ['disk' => $name], 'warning');
            }
        } catch (Throwable $e) {
            return self::skip($kind, $source, 'Storage write failed', ['disk' => $name, 'error' => self::describe($e)], 'warning');
        }

        return [
            'disk' => $name,
            'path' => $path,
            'url' => self::storage() === 'cloud' ? $disk->url($path) : url($disk->url($path)),
            'size' => strlen($encoded['bytes']),
            'width' => $encoded['width'],
            'height' => $encoded['height'],
        ];
    }

    /**
     * @return array{bytes: string, width: int, height: int}|null
     */
    public static function encode(string $kind, string $data, ?string $source = null): ?array
    {
        try {
            $image = ImageDriverManager::createImageManager(['decodeAnimation' => true, 'autoOrientation' => true, 'strip' => true])->decodeBinary($data);
            $maxPixels = (int) config('groups.images.max_pixels', 50000000);

            if ($image->width() * $image->height() > $maxPixels) {
                return self::skip($kind, $source, 'Too many pixels', ['width' => $image->width(), 'height' => $image->height(), 'max_pixels' => $maxPixels]);
            }

            if (count($image) > self::MAX_FRAMES) {
                return self::skip($kind, $source, 'Too many frames', ['frames' => count($image), 'max_frames' => self::MAX_FRAMES]);
            }

            $image = match ($kind) {
                'avatar' => $image->scaleDown((int) config('groups.images.avatar_size', 400), (int) config('groups.images.avatar_size', 400)),
                'header' => $image->scaleDown((int) config('groups.images.header_width', 1500)),
                'link' => $image->scaleDown(1200, 1200),
                default => $image->scaleDown((int) config('groups.images.photo_size', 4096), (int) config('groups.images.photo_size', 4096)),
            };

            $quality = (int) config_cache('pixelfed.image_quality');
            $bytes = $image->encode(new WebpEncoder($quality >= 1 && $quality <= 100 ? $quality : 80, true))->toString();

            if ($bytes === '') {
                return self::skip($kind, $source, 'Encoder returned no data', ['driver' => $image->driver()::class], 'warning');
            }

            return ['bytes' => $bytes, 'width' => $image->width(), 'height' => $image->height()];
        } catch (Throwable $e) {
            return self::skip($kind, $source, 'Could not decode or encode', [
                'bytes' => strlen($data),
                'driver' => config('image.driver'),
                'error' => self::describe($e),
            ], 'warning');
        }
    }

    protected static function skip(string $kind, ?string $source, string $reason, array $context = [], string $level = 'info'): null
    {
        Log::log($level, 'GroupImageCopyService: image not copied, '.$reason, array_merge(['kind' => $kind, 'source' => $source], $context));

        return null;
    }

    protected static function describe(Throwable $e): string
    {
        $messages = [];

        for ($current = $e; $current !== null; $current = $current->getPrevious()) {
            $messages[] = class_basename($current).': '.$current->getMessage().' at '.basename($current->getFile()).':'.$current->getLine();
        }

        return implode(' <- ', $messages);
    }

    protected static function apply(GroupImageCopy $copy, Group $group, string $source, ?int $width = null, ?int $height = null): void
    {
        $url = (string) $copy->url;

        if (in_array($copy->kind, ['avatar', 'header'], true)) {
            $fresh = Group::query()->find($group->id);
            $metadata = $fresh && is_array($fresh->metadata) ? $fresh->metadata : [];

            if (! $fresh || ($metadata[$copy->kind]['url'] ?? null) !== $source) {
                self::forget($copy, false);

                return;
            }

            if (($metadata[$copy->kind]['copy'] ?? null) === $url) {
                return;
            }

            $metadata[$copy->kind]['copy'] = $url;
            $fresh->metadata = $metadata;
            $fresh->saveQuietly();
            self::forgetGroup((int) $group->id);

            return;
        }

        if ($copy->kind === 'photo') {
            $media = GroupMedia::query()->find($copy->item_id);

            if (! $media || $media->url !== $source) {
                self::forget($copy, false);

                return;
            }

            if ($media->cdn_url === $url && $media->is_cached) {
                return;
            }

            $media->cdn_url = $url;
            $media->is_cached = 1;
            $media->width = $media->width ?: $width;
            $media->height = $media->height ?: $height;
            $media->saveQuietly();
            self::forgetMedia($media);

            return;
        }

        $post = GroupPost::query()->find($copy->item_id);

        if (! $post || self::linkImage($post) !== $source) {
            self::forget($copy, false);

            return;
        }

        $metadata = GroupContentHandler::metadata($post);

        if (($metadata['link']['copy'] ?? null) === $url) {
            return;
        }

        $metadata['link']['copy'] = $url;
        $post->metadata = json_encode($metadata, JSON_UNESCAPED_SLASHES);
        $post->saveQuietly();
        GroupApiService::forgetPost($post->group_id, $post->id);
    }

    protected static function restore(GroupImageCopy $copy): void
    {
        if (in_array($copy->kind, ['avatar', 'header'], true)) {
            $group = Group::query()->find($copy->group_id);
            $metadata = $group && is_array($group->metadata) ? $group->metadata : null;

            if ($group && $metadata !== null && isset($metadata[$copy->kind]['copy'])) {
                unset($metadata[$copy->kind]['copy']);
                $group->metadata = $metadata;
                $group->saveQuietly();
                self::forgetGroup((int) $group->id);
            }

            return;
        }

        if ($copy->kind === 'photo') {
            $media = GroupMedia::query()->find($copy->item_id);

            if (! $media || $media->local_user) {
                return;
            }

            if ($media->is_cached || $media->cdn_url !== $media->url) {
                $media->cdn_url = $media->url;
                $media->is_cached = 0;

                if ($copy->path !== null && $media->media_path === $copy->path) {
                    $media->media_path = 'remote/'.($media->is_comment ? 'c' : 'p').'/'.$media->status_id.'/'.max(1, (int) $media->order);
                }

                $media->saveQuietly();
                self::forgetMedia($media);
            }

            return;
        }

        $post = GroupPost::query()->find($copy->item_id);

        if (! $post) {
            return;
        }

        $metadata = GroupContentHandler::metadata($post);

        if (isset($metadata['link']['copy'])) {
            unset($metadata['link']['copy']);
            $post->metadata = json_encode($metadata, JSON_UNESCAPED_SLASHES);
            $post->saveQuietly();
            GroupApiService::forgetPost($post->group_id, $post->id);
        }
    }

    public static function forget(GroupImageCopy $copy, bool $restore = true): void
    {
        self::deleteFile($copy);

        if ($restore) {
            self::restore($copy);
        }

        $copy->delete();
        Cache::forget(self::STATS_KEY);
    }

    /**
     * @param  int[]  $itemIds
     */
    public static function dropItems(string $kind, array $itemIds): void
    {
        if ($itemIds === []) {
            return;
        }

        GroupImageCopy::query()
            ->where('kind', $kind)
            ->whereIn('item_id', $itemIds)
            ->get()
            ->each(fn (GroupImageCopy $copy) => self::forget($copy, false));
    }

    public static function dropKind(int $groupId, string $kind): void
    {
        GroupImageCopy::query()
            ->where('group_id', $groupId)
            ->where('kind', $kind)
            ->get()
            ->each(fn (GroupImageCopy $copy) => self::forget($copy, false));
    }

    public static function dropGroup(int $groupId): void
    {
        GroupImageCopy::query()
            ->where('group_id', $groupId)
            ->get()
            ->each(fn (GroupImageCopy $copy) => self::forget($copy, false));
    }

    protected static function deleteFile(GroupImageCopy $copy): void
    {
        if (! $copy->disk || ! $copy->path) {
            return;
        }

        try {
            Storage::disk($copy->disk)->delete($copy->path);
        } catch (Throwable) {
        }
    }

    public static function expire(int $limit = 500): int
    {
        $count = 0;
        $days = self::keepDays();

        if ($days > 0) {
            GroupImageCopy::query()
                ->whereIn('kind', self::EXPIRING)
                ->where('created_at', '<', now()->subDays($days))
                ->orderBy('id')
                ->limit($limit)
                ->get()
                ->each(function (GroupImageCopy $copy) use (&$count) {
                    self::forget($copy);
                    $count++;
                });
        }

        GroupImageCopy::query()
            ->whereIn('kind', ['avatar', 'header'])
            ->whereNotIn('group_id', GroupMember::query()->select('group_id')->where('local_profile', true)->where('join_request', false))
            ->orderBy('id')
            ->limit($limit)
            ->get()
            ->each(function (GroupImageCopy $copy) use (&$count) {
                self::forget($copy);
                $count++;
            });

        return $count;
    }

    public static function adopt(int $limit = 500): int
    {
        $disk = (string) config('filesystems.cloud');

        $media = GroupMedia::query()
            ->where('local_user', false)
            ->where('is_cached', true)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('group_image_copies')->where('kind', 'photo')->whereColumn('group_image_copies.item_id', 'group_media.id'))
            ->orderBy('id')
            ->limit($limit)
            ->get();

        foreach ($media as $item) {
            /** @var GroupMedia $item */
            if (! is_string($item->url) || ! is_string($item->cdn_url) || $item->cdn_url === $item->url) {
                $item->is_cached = 0;
                $item->saveQuietly();

                continue;
            }

            $copy = new GroupImageCopy;
            $copy->group_id = (int) $item->group_id;
            $copy->kind = 'photo';
            $copy->item_id = (int) $item->id;
            $copy->source_url = mb_substr($item->url, 0, 2048);
            $copy->disk = $disk;
            $copy->path = $item->media_path;
            $copy->url = $item->cdn_url;
            $copy->size = (int) $item->size;
            $copy->failed = false;
            $copy->created_at = $item->updated_at ?? now();
            $copy->save();
        }

        if ($media->isNotEmpty()) {
            Cache::forget(self::STATS_KEY);
        }

        return $media->count();
    }

    /**
     * @return array{count: int, bytes: int, failed: int, state: string|null}
     */
    public static function stats(): array
    {
        $stats = Cache::remember(self::STATS_KEY, 300, fn () => [
            'count' => GroupImageCopy::query()->where('failed', false)->count(),
            'bytes' => (int) GroupImageCopy::query()->where('failed', false)->sum('size'),
            'failed' => GroupImageCopy::query()->where('failed', true)->count(),
        ]);

        $state = Cache::get(self::STATE_KEY);

        return [...$stats, 'state' => in_array($state, ['copying', 'clearing'], true) ? $state : null];
    }

    public static function setState(?string $state): void
    {
        $state === null ? Cache::forget(self::STATE_KEY) : Cache::put(self::STATE_KEY, $state, now()->addHours(6));
        Cache::forget(self::STATS_KEY);
    }

    /**
     * @return Builder<Group>
     */
    public static function joinedGroups(): Builder
    {
        return Group::query()
            ->where('local', false)
            ->whereNull('status')
            ->whereIn('id', GroupMember::query()->select('group_id')->where('local_profile', true)->where('join_request', false));
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array<string, mixed>
     */
    public static function keepCopies(int $groupId, array $metadata): array
    {
        $current = Group::query()->whereKey($groupId)->value('metadata');
        $current = is_string($current) ? json_decode($current, true) : $current;

        foreach (['avatar', 'header'] as $kind) {
            $copy = is_array($current) ? ($current[$kind]['copy'] ?? null) : null;

            if (is_string($copy) && is_array($metadata[$kind] ?? null) && ($metadata[$kind]['url'] ?? null) === ($current[$kind]['url'] ?? null)) {
                $metadata[$kind]['copy'] = $copy;
            }
        }

        return $metadata;
    }

    public static function forgetGroup(int $groupId): void
    {
        GroupApiService::del($groupId);
        GroupService::del($groupId);
    }

    protected static function forgetMedia(GroupMedia $media): void
    {
        if ($media->is_comment) {
            GroupMediaService::delComment((int) $media->status_id);

            return;
        }

        GroupMediaService::del($media->status_id);
        GroupApiService::forgetPost($media->group_id, $media->status_id);
    }
}
