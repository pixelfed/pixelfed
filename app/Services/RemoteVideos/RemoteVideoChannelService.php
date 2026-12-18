<?php

namespace App\Services\RemoteVideos;

use App\Jobs\RemoteVideoPipeline\BackfillChannelVideos;
use App\Models\Profile;
use App\Models\RemoteVideo;
use App\Models\RemoteVideoChannel;
use App\Models\Status;
use App\Services\AccountService;
use App\Util\ActivityPub\Helpers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;

class RemoteVideoChannelService
{
    public const CACHE_KEY = 'pf:remote-video-channel:v1:';

    public const CACHE_TTL = 3600;

    public const BACKFILL_LIMIT = 12;

    public const OUTBOX_SCAN = 24;

    public const CHANNELS_LIMIT = 20;

    public static function looksLikeChannel(array $actor): bool
    {
        $types = array_filter((array) ($actor['type'] ?? []), 'is_string');

        if (! in_array('Group', $types, true) || self::ownerUrl($actor) === null) {
            return false;
        }

        if (array_key_exists('playlists', $actor)) {
            return true;
        }

        return ! self::isCommunity($actor) && VideoObjectParser::contextMentions($actor['@context'] ?? null, 'joinpeertube.org');
    }

    public static function isCommunity(array $actor): bool
    {
        foreach (['moderators', 'wall', 'sm:wall'] as $key) {
            if (array_key_exists($key, $actor)) {
                return true;
            }
        }

        $owner = $actor['attributedTo'] ?? null;

        return is_string($owner) && str_ends_with(rtrim($owner, '/'), '/moderators');
    }

    public static function ownerUrl(array $actor): ?string
    {
        $id = VideoObjectParser::url($actor['id'] ?? null);
        $owner = VideoObjectParser::actor($actor['attributedTo'] ?? null, 'Person');

        if ($id === null || $owner === null || $owner === $id) {
            return null;
        }

        return VideoObjectParser::host($owner) === VideoObjectParser::host($id) ? $owner : null;
    }

    public static function sync(Profile $profile, array $actor): void
    {
        if ($profile->domain === null) {
            return;
        }

        if (! self::looksLikeChannel($actor)) {
            if (self::isCommunity($actor) && RemoteVideoChannel::query()->where('profile_id', $profile->id)->delete() > 0) {
                self::forget($profile->id);
            }

            return;
        }

        $ownerUrl = self::ownerUrl($actor);
        $ownerId = Profile::query()->where('remote_url', $ownerUrl)->value('id');
        $row = RemoteVideoChannel::query()->firstOrNew(['profile_id' => $profile->id]);

        $row->owner_url = $ownerUrl;
        $row->provider = $row->provider ?: RemoteVideo::PROVIDER_PEERTUBE;

        if ($ownerId) {
            $row->owner_profile_id = $ownerId;
        }

        if (! $row->exists || $row->isDirty()) {
            self::save($row);
        }

        self::forget($profile->id);

        if ($row->owner_profile_id) {
            self::forget($row->owner_profile_id);
        }
    }

    public static function remember(Profile $channel, Profile $owner): void
    {
        $row = RemoteVideoChannel::query()->firstOrNew(['profile_id' => $channel->id]);

        if ($row->exists && (int) $row->owner_profile_id === (int) $owner->id) {
            return;
        }

        $row->owner_profile_id = $owner->id;
        $row->owner_url = $owner->remote_url;
        $row->provider = $row->provider ?: RemoteVideo::PROVIDER_PEERTUBE;

        self::save($row);
        self::forget($channel->id);
        self::forget($owner->id);
    }

    public static function isChannel(int|string|null $profileId): bool
    {
        if (! $profileId) {
            return false;
        }

        return (int) Cache::remember(self::CACHE_KEY.'is:'.$profileId, self::CACHE_TTL, function () use ($profileId) {
            return RemoteVideoChannel::query()->where('profile_id', $profileId)->exists() ? 1 : 0;
        }) === 1;
    }

    public static function channelIds(array $profileIds): array
    {
        if ($profileIds === []) {
            return [];
        }

        return RemoteVideoChannel::query()
            ->whereIn('profile_id', $profileIds)
            ->pluck('profile_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public static function statusIds(int|string $channelId): Builder
    {
        return RemoteVideo::query()->where('channel_profile_id', $channelId)->select('status_id');
    }

    public static function videoCount(int|string $channelId): int
    {
        return RemoteVideo::query()
            ->where('channel_profile_id', $channelId)
            ->whereIn('status_id', Status::query()->whereNull('deleted_at')->select('id'))
            ->count();
    }

    public static function forget(int|string $profileId): void
    {
        Cache::forget(self::CACHE_KEY.'is:'.$profileId);
        Cache::forget(self::CACHE_KEY.'profile:'.$profileId);
    }

    public static function profile(int|string $profileId): ?array
    {
        $payload = Cache::remember(self::CACHE_KEY.'profile:'.$profileId, self::CACHE_TTL, function () use ($profileId) {
            $row = RemoteVideoChannel::query()->where('profile_id', $profileId)->first();

            if ($row) {
                $owner = $row->owner_profile_id ? self::mini($row->owner_profile_id) : null;

                return [
                    'kind' => 'channel',
                    'provider' => $row->provider,
                    'host' => self::host($profileId),
                    'owner' => $owner,
                    'channels' => [],
                ];
            }

            $channels = RemoteVideoChannel::query()
                ->where('owner_profile_id', $profileId)
                ->orderBy('id')
                ->limit(self::CHANNELS_LIMIT)
                ->pluck('profile_id')
                ->map(fn ($id) => self::mini($id))
                ->filter()
                ->values()
                ->all();

            if ($channels === []) {
                return false;
            }

            return [
                'kind' => 'account',
                'provider' => RemoteVideo::PROVIDER_PEERTUBE,
                'host' => self::host($profileId),
                'owner' => null,
                'channels' => $channels,
            ];
        });

        return is_array($payload) ? $payload : null;
    }

    public static function followed(int|string $followingId): void
    {
        if (! self::isChannel($followingId)) {
            return;
        }

        $claimed = RemoteVideoChannel::query()
            ->where('profile_id', $followingId)
            ->whereNull('backfilled_at')
            ->update(['backfilled_at' => now()]);

        if ($claimed > 0) {
            BackfillChannelVideos::dispatch((int) $followingId)->onQueue('low');
        }
    }

    public static function outboxVideoIds(Profile $profile): array
    {
        $host = VideoObjectParser::host($profile->remote_url);
        $outbox = self::fetch($profile->outbox_url, $host);

        if ($outbox === null) {
            return [];
        }

        $pages = [];
        $first = $outbox['first'] ?? null;
        $page = is_string($first) ? self::fetch($first, $host) : (is_array($first) ? $first : null);

        if ($page !== null) {
            $pages[] = $page;
            $total = (int) ($outbox['totalItems'] ?? 0);
            $size = count(self::items($page));

            if (is_string($first) && $size > 0 && $total > $size && preg_match('/([?&]page=)1(?=&|$)/', $first)) {
                $last = (string) preg_replace('/([?&]page=)1(?=&|$)/', '${1}'.(int) ceil($total / $size), $first);
                $tail = self::fetch($last, $host);

                if ($tail !== null) {
                    $pages[] = $tail;
                }
            }
        }

        $ids = [];

        foreach ($pages as $page) {
            foreach (self::items($page) as $item) {
                $id = self::itemVideoId($item);

                if ($id !== null && VideoObjectParser::host($id) === $host && ! in_array($id, $ids, true)) {
                    $ids[] = $id;
                }

                if (count($ids) >= self::OUTBOX_SCAN) {
                    return $ids;
                }
            }
        }

        return $ids;
    }

    private static function items(array $page): array
    {
        $items = $page['orderedItems'] ?? $page['items'] ?? [];

        return is_array($items) && array_is_list($items) ? $items : [];
    }

    private static function itemVideoId(mixed $item): ?string
    {
        if (! is_array($item)) {
            return null;
        }

        if (VideoObjectParser::isVideo($item)) {
            return VideoObjectParser::url($item['id'] ?? null);
        }

        $type = $item['type'] ?? null;

        if (! in_array($type, ['Announce', 'Create'], true)) {
            return null;
        }

        $object = $item['object'] ?? null;

        if (is_string($object)) {
            return VideoObjectParser::url($object);
        }

        return VideoObjectParser::isVideo($object) ? VideoObjectParser::url($object['id'] ?? null) : null;
    }

    private static function fetch(mixed $url, ?string $host): ?array
    {
        if (! is_string($url) || $host === null || VideoObjectParser::host($url) !== $host || ! Helpers::validateUrl($url)) {
            return null;
        }

        $res = Helpers::fetchFromUrl($url);

        return is_array($res) ? $res : null;
    }

    private static function save(RemoteVideoChannel $row): void
    {
        try {
            $row->save();
        } catch (UniqueConstraintViolationException) {
            RemoteVideoChannel::query()
                ->where('profile_id', $row->profile_id)
                ->update(array_filter([
                    'owner_profile_id' => $row->owner_profile_id,
                    'owner_url' => $row->owner_url,
                ]));
        }
    }

    private static function mini(int|string $profileId): ?array
    {
        $account = AccountService::get($profileId, true);

        if (! is_array($account) || ! isset($account['id'])) {
            return null;
        }

        return [
            'id' => (string) $account['id'],
            'acct' => $account['acct'] ?? null,
            'username' => $account['username'] ?? null,
            'display_name' => $account['display_name'] ?? null,
            'avatar' => $account['avatar'] ?? null,
            'url' => $account['url'] ?? null,
        ];
    }

    private static function host(int|string $profileId): ?string
    {
        $domain = Profile::query()->whereKey($profileId)->value('domain');

        return is_string($domain) && $domain !== '' ? strtolower($domain) : null;
    }
}
