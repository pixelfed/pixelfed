<?php

namespace App\Services;

use App\Models\Media;
use App\Models\Notification;
use App\Models\Profile;
use App\Models\Status;
use App\Models\Story;
use App\Models\StoryShare;
use App\Models\UserSetting;
use App\Util\ActivityPub\Helpers;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Throwable;

class StoryShareService
{
    public const ALLOW = 'allow_story_shares';

    public const NOTIFY = 'notify_story_shares';

    public const ACTION = 'story:share';

    public const BUNDLE = 'since:';

    public const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

    public const REMOTE_HOURLY = 30;

    public static function setting(int $profileId, string $key): bool
    {
        $userId = Profile::query()->whereKey($profileId)->whereNull('domain')->value('user_id');

        if (! $userId) {
            return true;
        }

        $other = UserSetting::query()->where('user_id', $userId)->value('other');
        $other = is_string($other) ? json_decode($other, true) : $other;

        return ! is_array($other) || ($other[$key] ?? true) !== false;
    }

    public static function set(UserSetting $settings, string $key, bool $value): void
    {
        $other = is_array($settings->other) ? $settings->other : [];
        $other[$key] = $value;
        $settings->other = $other;
        $settings->save();
    }

    /**
     * @return array{status: Status, media: Media, author: Profile}
     */
    public static function shareable(Profile $sharer, int|string $statusId): array
    {
        $status = Status::query()->find($statusId);

        if ($status && $status->reblog_of_id) {
            $status = Status::query()->find($status->reblog_of_id);
        }

        if (! $status instanceof Status || $status->scope !== 'public' || $status->visibility !== 'public') {
            abort(404, 'This post is not available.');
        }

        $author = Profile::query()->find($status->profile_id);

        if (! $author instanceof Profile || $author->status !== null) {
            abort(404, 'This post is not available.');
        }

        abort_if((bool) $status->is_nsfw, 422, 'Posts marked sensitive cannot be added to a story.');

        $media = null;

        foreach (Media::query()->where('status_id', $status->id)->orderBy('order')->get() as $item) {
            if (str_starts_with((string) $item->mime, 'image/') || (str_starts_with((string) $item->mime, 'video/') && ($item->thumbnail_url || $item->thumbnail_path))) {
                $media = $item;

                break;
            }
        }

        if (! $media) {
            abort(422, 'Only posts with a photo or video can be added to a story.');
        }
        abort_if(in_array((int) $sharer->id, array_map('intval', UserFilterService::blocks((int) $author->id)), true), 403, 'You cannot add this post to your story.');
        abort_if(
            (int) $author->id !== (int) $sharer->id && $author->domain === null && ! self::setting((int) $author->id, self::ALLOW),
            403,
            $author->username.' does not let people add their posts to stories.'
        );

        return ['status' => $status, 'media' => $media, 'author' => $author];
    }

    /**
     * @return array<string, mixed>
     */
    public static function card(Profile $sharer, int|string $statusId): array
    {
        ['status' => $status, 'media' => $media, 'author' => $author] = self::shareable($sharer, $statusId);
        $account = AccountService::get((int) $author->id, true);

        return [
            'id' => (string) $status->id,
            'url' => $status->url(),
            'username' => $account['username'] ?? $author->username,
            'acct' => $account['acct'] ?? $author->username,
            'image' => url('/api/v1.2/stories/share/'.$status->id.'/image'),
            'avatar' => url('/api/v1.2/stories/share/'.$status->id.'/image?part=avatar'),
            'width' => $media->width ? (int) $media->width : null,
            'height' => $media->height ? (int) $media->height : null,
        ];
    }

    /**
     * @return array{bytes: string, mime: string}|null
     */
    public static function image(Profile $sharer, int|string $statusId, string $part): ?array
    {
        ['media' => $media, 'author' => $author] = self::shareable($sharer, $statusId);

        if ($part === 'avatar') {
            return self::avatar($author);
        }

        $video = str_starts_with((string) $media->mime, 'video/');

        if (! $media->remote_media && ! $media->cdn_url) {
            $path = $video ? $media->thumbnail_path : $media->media_path;

            if (is_string($path) && $path !== '') {
                return self::read($path);
            }
        }

        $url = $video ? $media->thumbnailUrl() : $media->url();

        return is_string($url) ? self::fetch($url) : null;
    }

    /**
     * @return array{bytes: string, mime: string}|null
     */
    public static function avatar(Profile $author): ?array
    {
        $account = AccountService::get((int) $author->id, true);

        return is_string($account['avatar'] ?? null) ? self::fetch($account['avatar']) : null;
    }

    /**
     * @return array{bytes: string, mime: string}|null
     */
    public static function fetch(string $url): ?array
    {
        $local = rtrim((string) config('app.url'), '/').'/storage/';

        if (str_starts_with($url, $local)) {
            return self::read('public/'.ltrim(substr(strtok($url, '?') ?: $url, strlen($local)), '/'));
        }

        $max = max(1, (int) config_cache('pixelfed.max_photo_size')) * 1000;
        $head = SecureMediaFetchService::head($url, $max);

        if (! is_array($head) || ! in_array($head['mime'], self::IMAGE_TYPES, true) || $head['length'] > $max) {
            return null;
        }

        $bytes = SecureMediaFetchService::get($url, $max, $head['length'] ?: null);

        return is_string($bytes) && $bytes !== '' ? ['bytes' => $bytes, 'mime' => $head['mime']] : null;
    }

    /**
     * @return array{bytes: string, mime: string}|null
     */
    public static function read(string $path): ?array
    {
        if (str_contains($path, '..')) {
            return null;
        }

        try {
            $disk = Storage::disk((string) config('filesystems.default'));

            if (! $disk->exists($path)) {
                return null;
            }

            $bytes = (string) $disk->get($path);
            $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        } catch (Throwable) {
            return null;
        }

        return in_array($mime, self::IMAGE_TYPES, true) ? ['bytes' => $bytes, 'mime' => $mime] : null;
    }

    /**
     * @param  array{x: float, y: float, w: float, h: float}|null  $box
     * @return array<string, mixed>
     */
    public static function attach(Story $story, Status $status, Profile $author, ?array $box): array
    {
        $post = [
            'id' => (string) $status->id,
            'url' => $status->url(),
            'uri' => $status->uri ?: $status->permalink(''),
            'profile_id' => (string) $author->id,
            'box' => $box,
        ];

        $data = is_array($story->story) ? $story->story : [];
        $data['post'] = $post;
        $story->story = $data;

        return $post;
    }

    public static function record(Story $story, Status $status, Profile $sharer): StoryShare
    {
        $share = StoryShare::query()->firstOrCreate(['story_id' => (int) $story->id], [
            'status_id' => (int) $status->id,
            'status_profile_id' => (int) $status->profile_id,
            'profile_id' => (int) $sharer->id,
        ]);

        self::notify($share);

        return $share;
    }

    public static function notify(StoryShare $share): void
    {
        $authorId = (int) $share->status_profile_id;
        $sharerId = (int) $share->profile_id;

        if ($authorId === $sharerId || ! Profile::query()->whereKey($authorId)->whereNull('domain')->exists()) {
            return;
        }

        if (! self::setting($authorId, self::NOTIFY) || ! self::setting($authorId, self::ALLOW)) {
            return;
        }

        $filtered = array_map('intval', array_merge(UserFilterService::blocks($authorId), UserFilterService::mutes($authorId)));

        if (in_array($sharerId, $filtered, true)) {
            return;
        }

        $open = Notification::query()
            ->where('profile_id', $authorId)
            ->where('action', self::ACTION)
            ->where('item_type', StoryShare::class)
            ->whereNull('read_at')
            ->whereIn('item_id', StoryShare::query()->select('id')->where('status_id', $share->status_id))
            ->latest('id')
            ->first();

        $message = $open?->message;
        $since = is_string($message) && str_starts_with($message, self::BUNDLE) ? $message : self::BUNDLE.now()->toAtomString();

        if ($open) {
            NotificationService::del($authorId, $open->id);
            $open->delete();
        }

        $notification = new Notification;
        $notification->profile_id = $authorId;
        $notification->actor_id = $sharerId;
        $notification->action = self::ACTION;
        $notification->item_id = $share->id;
        $notification->item_type = StoryShare::class;
        $notification->message = $since;
        $notification->save();

        NotificationService::setNotification($notification);
        NotificationService::set($authorId, $notification->id);
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function present(Notification $notification): ?array
    {
        $share = StoryShare::query()->find($notification->item_id);

        if (! $share) {
            return null;
        }

        $message = (string) $notification->message;
        $since = str_starts_with($message, self::BUNDLE) ? self::parse(substr($message, strlen(self::BUNDLE))) : null;

        $count = StoryShare::query()
            ->where('status_id', $share->status_id)
            ->when($since, fn ($q) => $q->where('created_at', '>=', $since))
            ->when($notification->read_at, fn ($q) => $q->where('created_at', '<=', $notification->read_at))
            ->distinct()
            ->count('profile_id');

        $live = Story::query()
            ->whereKey($share->story_id)
            ->where('active', true)
            ->where('expires_at', '>', now())
            ->exists();

        return [
            'id' => (string) $share->id,
            'count' => max(1, $count),
            'story_profile_id' => (string) $share->profile_id,
            'live' => $live,
            'status_id' => (string) $share->status_id,
        ];
    }

    protected static function parse(string $value): ?Carbon
    {
        try {
            return Carbon::parse($value);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function carouselPost(mixed $post): ?array
    {
        if (! is_array($post) || ! is_string($post['url'] ?? null)) {
            return null;
        }

        $box = is_array($post['box'] ?? null) ? array_map('floatval', array_intersect_key($post['box'], array_flip(['x', 'y', 'w', 'h']))) : null;
        $box = $box && count($box) === 4 ? $box : null;

        if (($post['kind'] ?? null) === GroupStoryShareService::KIND) {
            return GroupStoryShareService::carouselPost($post, $box);
        }

        $id = is_string($post['id'] ?? null) || is_int($post['id'] ?? null) ? (string) $post['id'] : null;
        $status = $id ? StatusService::get($id, false) : null;

        return [
            'id' => $status ? (string) $status['id'] : null,
            'username' => $status['account']['acct'] ?? null,
            'url' => $post['url'],
            'available' => $id === null || ($status && ($status['visibility'] ?? null) === 'public'),
            'box' => $box,
        ];
    }

    public static function forgetStory(int $storyId): void
    {
        StoryShare::query()->where('story_id', $storyId)->delete();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromRemote(Story $story, Profile $sharer, array $payload): void
    {
        $href = self::linkedPost($payload);

        if ($href === null) {
            return;
        }

        $status = self::localStatus($href);
        $groupPost = $status ? null : GroupStoryShareService::localPost($href);

        if ($groupPost) {
            GroupStoryShareService::fromRemote($story, $sharer, $groupPost, $href);

            return;
        }

        $data = is_array($story->story) ? $story->story : [];
        $data['post'] = ['id' => $status ? (string) $status->id : null, 'url' => $status ? $status->url() : $href, 'uri' => $href, 'box' => null];
        $story->story = $data;
        $story->saveQuietly();

        if (! $status || $status->scope !== 'public' || $status->visibility !== 'public') {
            return;
        }

        if (in_array((int) $sharer->id, array_map('intval', UserFilterService::blocks((int) $status->profile_id)), true)) {
            return;
        }

        if (! self::remoteAllowed($sharer)) {
            return;
        }

        if (self::setting((int) $status->profile_id, self::ALLOW)) {
            self::record($story, $status, $sharer);
        }
    }

    public static function remoteAllowed(Profile $sharer): bool
    {
        $key = 'pf:story-shares:remote:'.$sharer->id;
        Cache::add($key, 0, now()->addHour());

        return (int) Cache::increment($key) <= self::REMOTE_HOURLY;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function linkedPost(array $payload): ?string
    {
        $tags = $payload['tag'] ?? [];
        $tags = is_array($tags) && ! array_is_list($tags) ? [$tags] : (is_array($tags) ? $tags : []);

        foreach ($tags as $tag) {
            if (! is_array($tag) || ($tag['type'] ?? null) !== 'Link' || ! is_string($tag['href'] ?? null)) {
                continue;
            }

            $href = $tag['href'];

            if (strlen($href) > 2000) {
                continue;
            }

            if (in_array(strtolower((string) parse_url($href, PHP_URL_HOST)), self::localHosts(), true)) {
                return $href;
            }

            if (str_starts_with(strtolower($href), 'https://') && Helpers::validateUrl($href)) {
                return $href;
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    public static function localHosts(): array
    {
        return array_values(array_filter([
            strtolower((string) config('pixelfed.domain.app')),
            strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST)),
        ]));
    }

    public static function localStatus(string $href): ?Status
    {
        $host = strtolower((string) parse_url($href, PHP_URL_HOST));

        if ($host === '' || ! in_array($host, self::localHosts(), true)) {
            return Status::query()->where('uri', $href)->orWhere('object_url', $href)->first();
        }

        if (! preg_match('#/(?:p/[^/]+|users/[^/]+/statuses)/(\d+)/?$#', (string) parse_url($href, PHP_URL_PATH), $match)) {
            return null;
        }

        return Status::query()->whereKey($match[1])->whereNull('uri')->first();
    }
}
