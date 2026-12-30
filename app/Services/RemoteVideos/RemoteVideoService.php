<?php

namespace App\Services\RemoteVideos;

use App\Jobs\HomeFeedPipeline\FeedInsertRemotePipeline;
use App\Jobs\StatusPipeline\StatusTagsPipeline;
use App\Models\Profile;
use App\Models\RemoteVideo;
use App\Models\ReplyApproval;
use App\Models\Status;
use App\Services\Account\AccountStatService;
use App\Services\AccountService;
use App\Services\FollowerService;
use App\Services\InstanceService;
use App\Services\PostLanguageService;
use App\Services\SanitizeService;
use App\Services\StatusService;
use App\Util\ActivityPub\Helpers;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class RemoteVideoService
{
    public const CACHE_KEY = 'pf:remote-video:v1:';

    public const CACHE_TTL = 86400;

    public const EMBED_PARAMS = ['p2p' => '0', 'warningTitle' => '0', 'title' => '0'];

    public const CARD_WIDTH = 560;

    public const DEFAULT_ASPECT = 1.7778;

    public static function isVideoObject(mixed $object): bool
    {
        return VideoObjectParser::isVideo($object);
    }

    public static function isVideoStatus(mixed $status): bool
    {
        return is_array($status) && ($status['pf_type'] ?? null) === RemoteVideo::STATUS_TYPE;
    }

    public static function store(array $object, bool $requireAudience = false): ?Status
    {
        $video = self::parse($object);

        if ($video === null) {
            return null;
        }

        $existing = Status::withTrashed()
            ->where(fn ($query) => $query->where('object_url', $video['id'])->orWhere('uri', $video['id']))
            ->first();

        if ($existing) {
            if ($existing->trashed()) {
                return null;
            }

            $author = Profile::query()->find($existing->profile_id);

            if (! $author || strcasecmp((string) $author->remote_url, $video['author']) !== 0) {
                return $existing;
            }

            if ($existing->type !== RemoteVideo::STATUS_TYPE) {
                if ($existing->in_reply_to_id || $existing->reblog_of_id) {
                    return $existing;
                }

                $existing->type = RemoteVideo::STATUS_TYPE;
            }

            self::refresh($existing, $video, $object, $author);

            return $existing;
        }

        $author = Helpers::profileFirstOrNew($video['author']);

        if (! $author || $author->domain === null || strcasecmp((string) $author->remote_url, $video['author']) !== 0) {
            return null;
        }

        $channel = $video['channel'] ? Helpers::profileFirstOrNew($video['channel']) : null;

        if ($channel && ($channel->domain === null || (int) $channel->id === (int) $author->id)) {
            $channel = null;
        }

        if ($channel) {
            RemoteVideoChannelService::remember($channel, $author);
        }

        if ($requireAudience && ! self::hasLocalAudience($author, $channel)) {
            return null;
        }

        $scope = Helpers::getScope(['url' => $video['watch_url']] + $object, $video['id']);

        if (! in_array($scope, ['public', 'unlisted'], true)) {
            return null;
        }

        if ($author->unlisted && $scope === 'public') {
            $scope = 'unlisted';
        }

        $status = self::createStatus($video, $object, $author, $scope);

        if (! $status) {
            return null;
        }

        self::saveVideo($status, $video, $author, $channel ? (int) $channel->id : null);

        if (isset($object['tag']) && is_array($object['tag']) && $object['tag'] !== []) {
            StatusTagsPipeline::dispatch($object, $status);
        }

        if ($status->wasRecentlyCreated) {
            AccountStatService::incrementPostCount($author->id);

            if (! FeedInsertRemotePipeline::isTooOld($status->created_at)) {
                FeedInsertRemotePipeline::dispatch($status->id, $author->id)->onQueue('feed');
            }
        }

        return $status;
    }

    public static function findByWatchUrl(string $url): ?Status
    {
        if (VideoObjectParser::url($url) === null) {
            return null;
        }

        $id = RemoteVideo::query()->where('watch_url', $url)->value('status_id');

        return $id ? Status::query()->where('type', RemoteVideo::STATUS_TYPE)->find($id) : null;
    }

    public static function update(array $object, string $actorUrl): bool
    {
        $video = self::parse($object);

        if ($video === null || strcasecmp($video['author'], $actorUrl) !== 0) {
            return false;
        }

        $status = Status::query()
            ->where('object_url', $video['id'])
            ->where('type', RemoteVideo::STATUS_TYPE)
            ->first();

        $author = $status ? Profile::query()->find($status->profile_id) : null;

        if (! $status || ! $author || strcasecmp((string) $author->remote_url, $actorUrl) !== 0) {
            return false;
        }

        self::refresh($status, $video, $object, $author);

        return true;
    }

    public static function announcedByItsChannel(Status $parent, Profile $actor): bool
    {
        if ($parent->type !== RemoteVideo::STATUS_TYPE) {
            return false;
        }

        $row = RemoteVideo::query()->where('status_id', $parent->id)->first(['channel_profile_id', 'profile_id']);

        if (! $row) {
            return false;
        }

        if ($row->channel_profile_id !== null && (int) $row->channel_profile_id === (int) $actor->id) {
            return true;
        }

        $owner = Profile::query()->find($row->profile_id);

        return $owner !== null
            && $actor->domain !== null
            && strcasecmp((string) $actor->domain, (string) $owner->domain) === 0
            && in_array($actor->actor_type, ['Application', 'Service'], true);
    }

    public static function hasLocalAudience(Profile $author, ?Profile $channel): bool
    {
        if (config('federation.activitypub.ingest.store_notes_without_followers')) {
            return true;
        }

        if (FollowerService::followerCount($author->id, true) > 0) {
            return true;
        }

        return $channel !== null && FollowerService::followerCount($channel->id, true) > 0;
    }

    public static function feedFollowerIds(int|string $statusId, mixed $type, array $ids): array
    {
        if ($type !== RemoteVideo::STATUS_TYPE) {
            return $ids;
        }

        $channel = RemoteVideo::query()->where('status_id', $statusId)->value('channel_profile_id');

        if (! $channel) {
            return $ids;
        }

        return array_values(array_unique(array_merge($ids, FollowerService::localFollowerIds($channel))));
    }

    public static function get(int|string $statusId): ?array
    {
        $row = Cache::remember(self::CACHE_KEY.$statusId, self::CACHE_TTL, function () use ($statusId) {
            $video = RemoteVideo::query()->where('status_id', $statusId)->first();

            return $video ? $video->only([
                'status_id',
                'profile_id',
                'channel_profile_id',
                'provider',
                'title',
                'watch_url',
                'embed_url',
                'thumbnail_url',
                'thumbnail_width',
                'thumbnail_height',
                'aspect_ratio',
                'duration',
                'is_live',
                'views',
                'comments_policy',
            ]) : false;
        });

        return is_array($row) ? $row : null;
    }

    public static function forget(int|string $statusId): void
    {
        Cache::forget(self::CACHE_KEY.$statusId);
    }

    public static function entity(array $status): ?array
    {
        $row = self::get($status['id'] ?? 0);

        if ($row === null) {
            return null;
        }

        $channel = $row['channel_profile_id'] ? AccountService::get($row['channel_profile_id'], true) : null;

        return [
            'provider' => $row['provider'],
            'title' => $row['title'],
            'host' => VideoObjectParser::host($row['watch_url']),
            'watch_url' => $row['watch_url'],
            'embed_url' => $row['embed_url'] ? self::embedSrc($row['embed_url'], true) : null,
            'thumbnail' => $row['thumbnail_url'] ? [
                'url' => $row['thumbnail_url'],
                'width' => $row['thumbnail_width'],
                'height' => $row['thumbnail_height'],
            ] : null,
            'aspect_ratio' => self::aspect($row),
            'duration' => $row['duration'],
            'live' => (bool) $row['is_live'],
            'views' => (int) $row['views'],
            'comments' => self::commentsLabel((int) $row['comments_policy']),
            'channel' => is_array($channel) && isset($channel['id']) ? [
                'id' => (string) $channel['id'],
                'acct' => $channel['acct'] ?? null,
                'username' => $channel['username'] ?? null,
                'display_name' => $channel['display_name'] ?? null,
                'avatar' => $channel['avatar'] ?? null,
                'url' => $channel['url'] ?? null,
            ] : null,
        ];
    }

    public static function decorate(array $status): array
    {
        if (isset($status['reblog']) && is_array($status['reblog'])) {
            $status['reblog'] = self::decorate($status['reblog']);
        }

        if (self::isVideoStatus($status)) {
            $status['video'] = self::entity($status);
        }

        return $status;
    }

    public static function mastodon(array $status): array
    {
        if (isset($status['reblog']) && is_array($status['reblog'])) {
            $status['reblog'] = self::mastodon($status['reblog']);
        }

        if (! self::isVideoStatus($status)) {
            return $status;
        }

        $row = self::get($status['id'] ?? 0);

        if ($row === null) {
            return $status;
        }

        $status['card'] = self::card($status, $row);
        $status['content'] = '<p><a href="'.e($row['watch_url']).'" rel="nofollow noopener noreferrer" target="_blank">'.e($row['title']).'</a></p>'.($status['content'] ?? '');

        return $status;
    }

    public static function card(array $status, array $row): array
    {
        $aspect = self::aspect($row);
        $height = (int) round(self::CARD_WIDTH / $aspect);
        $host = (string) VideoObjectParser::host($row['watch_url']);
        $embed = $row['embed_url'] ? self::embedSrc($row['embed_url'], false) : null;
        $account = is_array($status['account'] ?? null) ? $status['account'] : [];

        return [
            'url' => $row['watch_url'],
            'title' => $row['title'],
            'description' => Str::limit(trim((string) ($status['content_text'] ?? strip_tags((string) ($status['content'] ?? '')))), 200, ''),
            'type' => 'video',
            'author_name' => (string) ($account['display_name'] ?? $account['username'] ?? ''),
            'author_url' => (string) ($account['url'] ?? ''),
            'provider_name' => $host,
            'provider_url' => VideoObjectParser::origin($row['watch_url']),
            'html' => $embed ? '<iframe src="'.e($embed).'" width="'.self::CARD_WIDTH.'" height="'.$height.'" sandbox="allow-same-origin allow-scripts allow-popups allow-forms" allow="fullscreen; picture-in-picture" allowfullscreen="true" frameborder="0"></iframe>' : '',
            'width' => self::CARD_WIDTH,
            'height' => $height,
            'image' => $row['thumbnail_url'],
            'image_description' => '',
            'embed_url' => $embed ?? '',
            'blurhash' => null,
            'published_at' => null,
            'language' => null,
            'authors' => [],
        ];
    }

    public static function hiddenFromV1(?array $status): bool
    {
        if (! is_array($status) || ! request()->has('_pe')) {
            return false;
        }

        return self::isVideoStatus($status) || self::isVideoStatus($status['reblog'] ?? null);
    }

    public static function embedSrc(string $url, bool $autoplay): string
    {
        $params = self::EMBED_PARAMS + ($autoplay ? ['autoplay' => '1'] : []);

        return $url.(str_contains($url, '?') ? '&' : '?').http_build_query($params);
    }

    public static function commentsLabel(int $policy): string
    {
        return match ($policy) {
            RemoteVideo::COMMENTS_OFF => 'off',
            RemoteVideo::COMMENTS_APPROVAL => 'approval',
            default => 'open',
        };
    }

    public static function purge(int|string $statusId): void
    {
        RemoteVideo::query()->where('status_id', $statusId)->delete();
        ReplyApproval::query()->where('status_id', $statusId)->delete();
        self::forget($statusId);
    }

    private static function parse(array $object): ?array
    {
        $video = VideoObjectParser::parse($object);

        if ($video === null || ! Helpers::validateTimestamp($video['published'])) {
            return null;
        }

        foreach (['id', 'author', 'watch_url'] as $key) {
            if (! Helpers::validateUrl($video[$key])) {
                return null;
            }
        }

        if ($video['channel'] !== null && ! Helpers::validateUrl($video['channel'])) {
            $video['channel'] = null;
        }

        if ($video['embed_url'] !== null && ! Helpers::validateUrl($video['embed_url'])) {
            $video['embed_url'] = null;
        }

        if ($video['thumbnail'] !== null && ! Helpers::validateUrl($video['thumbnail']['url'])) {
            $video['thumbnail'] = null;
        }

        return $video;
    }

    private static function aspect(array $row): float
    {
        if ($row['aspect_ratio']) {
            return (float) $row['aspect_ratio'];
        }

        if ($row['thumbnail_width'] && $row['thumbnail_height']) {
            return round($row['thumbnail_width'] / $row['thumbnail_height'], 4);
        }

        return self::DEFAULT_ASPECT;
    }

    private static function attributes(array $video, array $object, Profile $author): array
    {
        $html = $video['description'] !== '' ? app(SanitizeService::class)->html($video['description']) : '';
        $host = VideoObjectParser::host($video['id']);
        $cw = $video['sensitive'] || in_array($host, InstanceService::getNsfwDomains(), true) || (bool) $author->cw;
        $summary = $cw && $video['summary'] ? trim(strip_tags(app(SanitizeService::class)->html($video['summary']))) : null;

        return [
            'caption' => strip_tags($html),
            'rendered' => $html,
            'is_nsfw' => $cw,
            'cw_summary' => $summary !== '' ? $summary : null,
            'comments_disabled' => $video['comments_policy'] === RemoteVideo::COMMENTS_OFF,
            'language' => PostLanguageService::fromObject($object),
        ];
    }

    private static function createStatus(array $video, array $object, Profile $author, string $scope): ?Status
    {
        $attributes = self::attributes($video, $object, $author) + [
            'profile_id' => $author->id,
            'url' => $video['id'],
            'object_url' => $video['id'],
            'created_at' => Carbon::parse($video['published'])->tz('UTC'),
            'local' => false,
            'scope' => $scope,
            'visibility' => $scope,
            'type' => RemoteVideo::STATUS_TYPE,
        ];

        try {
            return Status::updateOrCreate(['uri' => $video['id']], $attributes);
        } catch (UniqueConstraintViolationException) {
            $existing = Status::withTrashed()
                ->where(fn ($query) => $query->where('uri', $video['id'])->orWhere('object_url', $video['id']))
                ->first();

            return $existing && ! $existing->trashed() && (int) $existing->profile_id === (int) $author->id ? $existing : null;
        }
    }

    private static function refresh(Status $status, array $video, array $object, Profile $author): void
    {
        $status->fill(self::attributes($video, $object, $author));

        if ($status->isDirty()) {
            $status->save();
        }

        $channel = $video['channel'] ? Profile::query()->where('remote_url', $video['channel'])->value('id') : null;
        $channel ??= RemoteVideo::query()->where('status_id', $status->id)->value('channel_profile_id');

        self::saveVideo($status, $video, $author, $channel !== null ? (int) $channel : null);
        StatusService::del($status->id);
    }

    private static function saveVideo(Status $status, array $video, Profile $author, ?int $channelId): void
    {
        $attributes = [
            'profile_id' => $author->id,
            'channel_profile_id' => $channelId,
            'provider' => $video['provider'],
            'title' => $video['title'],
            'watch_url' => $video['watch_url'],
            'embed_url' => $video['embed_url'],
            'thumbnail_url' => $video['thumbnail']['url'] ?? null,
            'thumbnail_width' => $video['thumbnail']['width'] ?? null,
            'thumbnail_height' => $video['thumbnail']['height'] ?? null,
            'aspect_ratio' => $video['aspect_ratio'],
            'duration' => $video['duration'],
            'is_live' => $video['is_live'],
            'views' => $video['views'],
            'comments_policy' => $video['comments_policy'],
        ];

        try {
            RemoteVideo::updateOrCreate(['status_id' => $status->id], $attributes);
        } catch (UniqueConstraintViolationException) {
            RemoteVideo::query()->where('status_id', $status->id)->update($attributes);
        }

        self::forget($status->id);
    }
}
