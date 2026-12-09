<?php

namespace App\Services\LinkPreviews;

use App\Jobs\LinkPreviewPipeline\FetchLinkPreview;
use App\Models\Instance;
use App\Models\LinkPreview;
use App\Models\LinkPreviewUsage;
use App\Models\Profile;
use App\Models\User;
use App\Services\ActivityPubFetchService;
use App\Services\Groups\GroupSearchService;
use App\Services\InstanceService;
use App\Services\RemoteCollectionService;
use App\Services\RemoteStarterKitService;
use App\Services\SecureMediaFetchService;
use App\Services\UserFilterService;
use App\Services\UserRoleService;
use App\Util\ActivityPub\Helpers;
use App\Util\Media\Blurhash;
use App\Util\Media\ImageDriverManager;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Encoders\WebpEncoder;
use Throwable;

class LinkPreviewService
{
    public const int MAX = 3;

    public const int IMAGE_SIZE = 640;

    public const int IMAGE_BYTES = 8000000;

    public const int IMAGE_PIXELS = 40000000;

    protected const array IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

    protected const array TRACKING = ['fbclid', 'gclid', 'dclid', 'msclkid', 'mc_eid', 'mc_cid', 'igshid', 'yclid', '_hsenc', '_hsmi'];

    protected const array PATHS = [
        '~^/p/[^/]+/(\d+)$~' => 'status',
        '~^/i/web/post/(\d+)$~' => 'status',
        '~^/groups/(\d+)/p/(\d+)$~' => 'group_post',
        '~^/groups/(\d+)$~' => 'group',
        '~^/c/(\d+)$~' => 'collection',
        '~^/kits/(\d+)$~' => 'starter_kit',
        '~^/@([A-Za-z0-9_.-]+)$~' => 'account',
        '~^/([A-Za-z0-9_.-]+)$~' => 'account',
    ];

    protected const array OBJECTS = [
        'Group' => 'group',
        'Note' => 'post',
        'Article' => 'post',
        'Page' => 'post',
        'Question' => 'post',
        'Image' => 'post',
        'Video' => 'post',
        'Person' => 'account',
        'Service' => 'account',
        'Organization' => 'account',
        'Application' => 'account',
        'Collection' => 'collection',
        'OrderedCollection' => 'collection',
    ];

    /**
     * @return list<string>
     */
    public function urls(?string $body): array
    {
        if (! $body || ! str_contains($body, 'http')) {
            return [];
        }

        preg_match_all('~https?://[^\s<>"\']+~iu', $body, $matches);

        $urls = [];
        foreach ($matches[0] as $url) {
            $url = rtrim($url, '.,;:!?)]}\'"');
            if (! in_array($url, $urls, true)) {
                $urls[] = $url;
            }
            if (count($urls) === self::MAX) {
                break;
            }
        }

        return $urls;
    }

    public function isLocal(string $url): bool
    {
        return Helpers::isAppDomain((string) parse_url($url, PHP_URL_HOST));
    }

    /**
     * @return array{type: string, id: string, group_id?: string}|null
     */
    public function localRef(string $url): ?array
    {
        if (! $this->isLocal($url)) {
            return null;
        }

        $path = rtrim((string) parse_url($url, PHP_URL_PATH), '/');

        foreach (self::PATHS as $pattern => $type) {
            if (! preg_match($pattern, $path, $match)) {
                continue;
            }

            if ($type === 'group_post') {
                return ['type' => $type, 'id' => $match[2], 'group_id' => $match[1]];
            }

            if ($type === 'account') {
                $id = $this->localProfileId($match[1]);

                return $id ? ['type' => $type, 'id' => $id] : null;
            }

            return ['type' => $type, 'id' => $match[1]];
        }

        return null;
    }

    public function normalize(string $url): ?string
    {
        $parts = parse_url(trim($url));

        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        if (! in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            return null;
        }

        $host = Helpers::normalizeHostLoose($parts['host']);

        if (! $host) {
            return null;
        }

        $port = isset($parts['port']) && ! in_array($parts['port'], [80, 443], true) ? ':'.$parts['port'] : '';
        $path = ($parts['path'] ?? '') === '' ? '/' : $parts['path'];
        $query = array_filter(
            explode('&', $parts['query'] ?? ''),
            fn (string $pair) => $pair !== '' && ! $this->tracking(strtolower(urldecode(explode('=', $pair, 2)[0])))
        );

        return 'https://'.$host.$port.$path.($query ? '?'.implode('&', $query) : '');
    }

    public function remember(string $url): ?LinkPreview
    {
        $local = $this->isLocal($url);
        $ref = $local ? $this->localRef($url) : null;
        $normalized = $this->normalize($url);

        if (! $normalized || ($local && ! $ref)) {
            return null;
        }

        $host = (string) parse_url($normalized, PHP_URL_HOST);

        if (! $local && in_array($host, InstanceService::getBannedDomains(), true)) {
            return null;
        }

        return LinkPreview::query()->firstOrCreate(['url_hash' => hash('sha256', $normalized)], [
            'url' => $normalized,
            'host' => $host,
            'kind' => $ref['type'] ?? null,
            'object_id' => isset($ref['id']) ? (int) $ref['id'] : null,
            'parent_id' => isset($ref['group_id']) ? (int) $ref['group_id'] : null,
            'state' => $ref ? LinkPreview::READY : LinkPreview::PENDING,
        ]);
    }

    /**
     * @param  array{type: string, id: string, group_id?: string}  $ref
     */
    public function rememberObject(string $url, array $ref): ?LinkPreview
    {
        $preview = $this->remember($url);

        if ($preview && ! $preview->isReady()) {
            $this->resolved($preview, $ref);
        }

        return $preview;
    }

    public function attach(string $type, int $id, ?string $text, ?int $profileId, bool $fetch): void
    {
        $found = [];

        foreach ($this->urls($text) as $position => $url) {
            $preview = $this->remember($url);

            if (! $preview) {
                continue;
            }

            $found[$position] = $preview;

            if ($fetch && $profileId) {
                $this->queue($preview, $profileId);
            }
        }

        $this->link($type, $id, $found);
    }

    /**
     * @param  array<int, LinkPreview>  $previews
     */
    public function link(string $type, int $id, array $previews): void
    {
        $rows = [];

        foreach ($previews as $position => $preview) {
            $rows[] = [
                'link_preview_id' => $preview->id,
                'linkable_type' => $type,
                'linkable_id' => $id,
                'position' => $position,
            ];
        }

        if ($rows) {
            LinkPreviewUsage::query()->upsert($rows, ['linkable_type', 'linkable_id', 'position'], ['link_preview_id']);
        }
    }

    public function find(string $url): ?LinkPreview
    {
        $normalized = $this->normalize($url);

        return $normalized ? LinkPreview::query()->where('url_hash', hash('sha256', $normalized))->first() : null;
    }

    public function forget(string $type, int $id): void
    {
        LinkPreviewUsage::query()->where('linkable_type', $type)->where('linkable_id', $id)->delete();
    }

    /**
     * @param  list<int>  $ids
     * @return Collection<int, Collection<int, LinkPreviewUsage>>
     */
    public function usages(string $type, array $ids): Collection
    {
        if ($ids === []) {
            return collect();
        }

        return LinkPreviewUsage::query()
            ->with('preview')
            ->where('linkable_type', $type)
            ->whereIn('linkable_id', $ids)
            ->orderBy('position')
            ->get()
            ->groupBy('linkable_id');
    }

    public function due(LinkPreview $preview): bool
    {
        if ($preview->isObject() && $preview->isReady()) {
            return false;
        }

        if ($preview->state === LinkPreview::PENDING) {
            return true;
        }

        return $preview->refresh_after === null || $preview->refresh_after->isPast();
    }

    public function queue(LinkPreview $preview, int $profileId): bool
    {
        if (! $this->due($preview) || $this->isLocal($preview->url)) {
            return false;
        }

        FetchLinkPreview::dispatch($preview->id, $profileId)->onQueue('default');

        return true;
    }

    public function fetch(LinkPreview $preview, ?int $profileId = null, bool $private = true): ?int
    {
        if (! $this->due($preview) || $this->isLocal($preview->url)) {
            return null;
        }

        $user = $profileId ? User::query()->where('profile_id', $profileId)->first() : null;
        $resolver = $user && ! UserRoleService::denies($user, 'can-view-discover') ? $user : null;

        if ($resolver && $this->fediverseHost($preview->host) && ($ref = $this->resolveObject($preview->url, $resolver))) {
            $this->resolved($preview, $ref);

            return null;
        }

        $fetcher = $private ? app(LocalLinkPreviewFetcher::class) : app(LinkPreviewFetcher::class);
        $result = $fetcher->fetch($preview->url);

        if ($result->retryAfter !== null) {
            return $result->retryAfter;
        }

        if ($result->error !== null) {
            $this->failed($preview, $result->error);

            return null;
        }

        if ($resolver && $result->activitypub && $this->sameSite($preview->host, $result->activitypub) && ($ref = $this->resolveObject($result->activitypub, $resolver))) {
            $this->resolved($preview, $ref);

            return null;
        }

        $preview->fill([
            'kind' => LinkPreview::LINK,
            'object_id' => null,
            'parent_id' => null,
            'state' => LinkPreview::READY,
            'error' => null,
            'title' => $result->title,
            'description' => $result->description,
            'site_name' => $result->siteName,
            'failures' => 0,
            'fetched_at' => now(),
            'refresh_after' => now()->addSeconds(max(21600, min(604800, $result->maxAge ?? 86400))),
        ]);

        $this->storeImage($preview, $result->imageUrl);
        $preview->save();

        return null;
    }

    /**
     * @param  array{type: string, id: string, group_id?: string}  $ref
     */
    public function resolved(LinkPreview $preview, array $ref): void
    {
        $preview->fill([
            'kind' => $ref['type'],
            'object_id' => (int) $ref['id'],
            'parent_id' => isset($ref['group_id']) ? (int) $ref['group_id'] : null,
            'state' => LinkPreview::READY,
            'error' => null,
            'failures' => 0,
            'fetched_at' => now(),
            'refresh_after' => null,
        ]);

        $this->storeImage($preview, null);
        $preview->save();
    }

    public function failed(LinkPreview $preview, string $error): void
    {
        $failures = min(255, $preview->failures + 1);
        $final = in_array($error, [LinkPreviewResult::GONE, LinkPreviewResult::BLOCKED_HOST, LinkPreviewResult::INVALID_URL], true);

        $wait = match ($error) {
            LinkPreviewResult::INVALID_URL, LinkPreviewResult::BLOCKED_HOST => 2592000,
            LinkPreviewResult::GONE, LinkPreviewResult::NO_METADATA => 604800,
            LinkPreviewResult::UNSUPPORTED_TYPE, LinkPreviewResult::TOO_LARGE => 86400,
            default => [3600, 21600, 86400][min($failures, 3) - 1],
        };

        $preview->fill([
            'state' => $preview->isReady() && ! $final ? LinkPreview::READY : LinkPreview::FAILED,
            'error' => substr($error, 0, 32),
            'failures' => $failures,
            'refresh_after' => now()->addSeconds($wait),
        ]);

        if ($preview->state === LinkPreview::FAILED) {
            $this->storeImage($preview, null);
        }

        $preview->save();
    }

    /**
     * @return array{type: string, id: string, group_id?: string}|null
     */
    public function resolveObject(string $url, User $user): ?array
    {
        $body = ActivityPubFetchService::get($url);
        $object = is_string($body) ? json_decode($body, true) : null;

        if (! is_array($object)) {
            return null;
        }

        $kinds = array_values(array_intersect_key(self::OBJECTS, array_flip(array_filter((array) ($object['type'] ?? []), 'is_string'))));
        $kind = $kinds[0] ?? null;
        $pid = (int) $user->profile_id;

        if ($kind === 'group' || ($kind === 'post' && ! empty($object['audience']))) {
            $found = GroupSearchService::open($url, $pid, true);
            if ($found) {
                return $found['post']
                    ? ['type' => 'group_post', 'id' => (string) $found['post']->id, 'group_id' => (string) $found['group']->id]
                    : ['type' => 'group', 'id' => (string) $found['group']->id];
            }
        }

        if ($kind === 'post') {
            $status = Helpers::statusFetch($url);

            return $status ? ['type' => 'status', 'id' => (string) $status->id] : null;
        }

        if ($kind === 'account') {
            $profile = Helpers::profileFetch($url);

            return $profile ? ['type' => 'account', 'id' => (string) $profile->id] : null;
        }

        if ($kind === 'collection') {
            $kit = RemoteStarterKitService::resolveLink($url, $user);
            if ($kit) {
                return ['type' => 'starter_kit', 'id' => (string) $kit->id];
            }

            $collection = RemoteCollectionService::resolveLink($url, $user);

            return $collection ? ['type' => 'collection', 'id' => (string) $collection->id] : null;
        }

        return null;
    }

    public function blockedFor(LinkPreview $preview, int $profileId): bool
    {
        return in_array($preview->host, InstanceService::getBannedDomains(), true)
            || in_array($preview->host, (array) UserFilterService::domainBlocks($profileId), true);
    }

    protected function storeImage(LinkPreview $preview, ?string $url): void
    {
        if ($url !== null && $url === $preview->image_url && $preview->image_path) {
            return;
        }

        $oldDisk = $preview->image_disk;
        $oldPath = $preview->image_path;
        $file = $url ? $this->image($url) : null;

        $preview->fill([
            'image_disk' => $file['disk'] ?? null,
            'image_path' => $file['path'] ?? null,
            'image_url' => $file ? $url : null,
            'image_width' => $file['width'] ?? null,
            'image_height' => $file['height'] ?? null,
            'blurhash' => $file['blurhash'] ?? null,
        ]);

        if ($oldPath && $oldPath !== $preview->image_path) {
            $this->dropImage((string) $oldDisk, $oldPath, $preview->id);
        }
    }

    /**
     * @return array{disk: string, path: string, width: int, height: int, blurhash: string|null}|null
     */
    protected function image(string $url): ?array
    {
        $bytes = SecureMediaFetchService::get($url, self::IMAGE_BYTES);

        if (! is_string($bytes) || $bytes === '') {
            return null;
        }

        $info = @getimagesizefromstring($bytes);

        if (! is_array($info) || ! in_array($info['mime'], self::IMAGE_TYPES, true) || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > self::IMAGE_PIXELS) {
            return null;
        }

        try {
            $image = ImageDriverManager::createImageManager(['decodeAnimation' => false, 'autoOrientation' => true, 'strip' => true])
                ->decodeBinary($bytes)
                ->scaleDown(self::IMAGE_SIZE, self::IMAGE_SIZE);
            $encoded = $image->encode(new WebpEncoder(80, true))->toString();
        } catch (Throwable) {
            return null;
        }

        $hash = hash('sha256', $encoded);
        $path = 'link-previews/'.substr($hash, 0, 2).'/'.$hash.'.webp';
        $disk = config_cache('pixelfed.cloud_storage') ? (string) config('filesystems.cloud') : (string) config('filesystems.default');

        try {
            $target = Storage::disk($disk);

            if (! $target->exists('public/'.$path) && ! $target->put('public/'.$path, $encoded, 'public')) {
                return null;
            }
        } catch (Throwable $e) {
            report($e);

            return null;
        }

        return [
            'disk' => $disk,
            'path' => $path,
            'width' => $image->width(),
            'height' => $image->height(),
            'blurhash' => Blurhash::fromImage($image),
        ];
    }

    protected function dropImage(string $disk, string $path, int $except): void
    {
        if (LinkPreview::query()->where('image_path', $path)->whereKeyNot($except)->exists()) {
            return;
        }

        try {
            Storage::disk($disk ?: (string) config('filesystems.default'))->delete('public/'.$path);
        } catch (Throwable $e) {
            report($e);
        }
    }

    protected function fediverseHost(string $host): bool
    {
        return Cache::remember('pf:link-preview:fedi:'.$host, 3600, fn () => Instance::query()->where('domain', $host)->exists());
    }

    protected function sameSite(string $host, string $url): bool
    {
        $other = Helpers::normalizeHostLoose((string) parse_url($url, PHP_URL_HOST));

        return $other !== null && preg_replace('/^www\./', '', $other) === preg_replace('/^www\./', '', $host);
    }

    protected function tracking(string $key): bool
    {
        return str_starts_with($key, 'utm_') || in_array($key, self::TRACKING, true);
    }

    protected function localProfileId(string $username): ?string
    {
        $id = Cache::remember('pf:link-preview:user:'.strtolower($username), 3600, fn () => Profile::query()
            ->whereNull('domain')
            ->whereNull('status')
            ->where('username', $username)
            ->value('id') ?? 0);

        return $id ? (string) $id : null;
    }
}
