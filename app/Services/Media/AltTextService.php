<?php

namespace App\Services\Media;

use App\Jobs\StatusPipeline\StatusLocalUpdateActivityPubDeliverPipeline;
use App\Models\Media;
use App\Models\Status;
use App\Models\User;
use App\Services\Account\AccountStatService;
use App\Services\CircleService;
use App\Services\MediaService;
use App\Services\StatusService;
use App\Services\YearReview\YearReviewColors;
use App\Util\Media\Palette;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class AltTextService
{
    public const int PER_PAGE = 5;

    private const int MAX_SQUARES = 200;

    private const int SEND_DELAY = 300;

    private const string SEND_KEY = 'pf:alt-text:send:';

    private const string BLANK = "(media.caption is null or trim(media.caption) = '')";

    public static function clean(mixed $text): ?string
    {
        if (! is_string($text)) {
            return null;
        }

        $text = trim((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', mb_scrub($text)));

        return $text !== '' ? $text : null;
    }

    public static function counts(User $user): array
    {
        $row = self::photos($user)
            ->toBase()
            ->selectRaw('count(*) as total, sum(case when '.self::BLANK.' then 1 else 0 end) as missing')
            ->first();

        return ['total' => (int) ($row->total ?? 0), 'missing' => (int) ($row->missing ?? 0)];
    }

    public static function missing(User $user, int $limit = self::PER_PAGE): CursorPaginator
    {
        $page = self::photos($user)
            ->whereRaw(self::BLANK)
            ->orderByDesc('status_id')
            ->orderBy('id')
            ->cursorPaginate($limit);

        $ids = collect($page->items())->pluck('status_id')->unique();
        $statuses = Status::query()->whereIn('id', $ids)->get(['id', 'caption', 'created_at'])->keyBy('id');
        $albums = Media::query()
            ->whereIn('status_id', $ids)
            ->orderBy('order')
            ->orderBy('id')
            ->get(['id', 'status_id'])
            ->groupBy('status_id');

        return $page->through(fn (Media $media) => self::present(
            $media,
            $statuses->get($media->status_id),
            $albums->get($media->status_id, collect()),
        ));
    }

    public static function squares(User $user): array
    {
        $rows = self::photos($user)
            ->toBase()
            ->selectRaw('media.id, media.status_id, media.palette, media.blurhash, case when '.self::BLANK.' then 1 else 0 end as missing')
            ->orderByDesc('media.status_id')
            ->orderBy('media.id')
            ->get();

        $per = max(1, (int) ceil($rows->count() / self::MAX_SQUARES));

        return [
            'per' => $per,
            'squares' => $rows->chunk($per)->map(function (Collection $group) {
                $first = $group->first();
                $last = $group->last();

                return [
                    'color' => Palette::split($first->palette ?? YearReviewColors::fromBlurhash($first->blurhash))[0] ?? null,
                    'total' => $group->count(),
                    'missing' => (int) $group->sum('missing'),
                    'last' => ['status_id' => (string) $last->status_id, 'id' => (string) $last->id],
                ];
            })->values()->all(),
        ];
    }

    public static function find(User $user, int $id): Media
    {
        return self::photos($user)->findOrFail($id);
    }

    public static function describe(Media $media, string $caption): void
    {
        if ($media->caption === $caption) {
            return;
        }

        $media->caption = $caption;
        $media->save();

        MediaService::del($media->status_id);
        StatusService::del($media->status_id);

        self::send((int) $media->status_id);
    }

    public static function sends(): bool
    {
        return (bool) config_cache('pixelfed.alt_text.federate');
    }

    public static function sent(int $statusId): void
    {
        Cache::forget(self::SEND_KEY.$statusId);
    }

    private static function send(int $statusId): void
    {
        if (! self::sends() || ! config_cache('federation.activitypub.enabled')) {
            return;
        }

        $status = Status::query()->find($statusId);
        $days = max(0, (int) config('pixelfed.alt_text.federate_days', 365));

        if (! $status || $status->created_at->lt(now()->subDays($days))) {
            return;
        }

        if (! Cache::add(self::SEND_KEY.$statusId, 1, self::SEND_DELAY * 2)) {
            return;
        }

        StatusLocalUpdateActivityPubDeliverPipeline::dispatch($status, true)->delay(now()->addSeconds(self::SEND_DELAY));
    }

    private static function photos(User $user): Builder
    {
        return Media::query()
            ->where('media.user_id', $user->id)
            ->where('media.profile_id', $user->profile_id)
            ->where('media.mime', 'like', 'image/%')
            ->where('media.remote_media', false)
            ->whereNull('media.provider')
            ->whereIn('media.status_id', Status::query()
                ->select('id')
                ->where('profile_id', $user->profile_id)
                ->whereIn('type', AccountStatService::COUNTABLE_STATUS_TYPES)
                ->whereIn('scope', [...AccountStatService::COUNTED_SCOPES, ...CircleService::SCOPES])
                ->whereNull('in_reply_to_id')
                ->whereNull('reblog_of_id'));
    }

    private static function present(Media $media, ?Status $status, Collection $album): array
    {
        return [
            'id' => (string) $media->id,
            'status_id' => (string) $media->status_id,
            'created_at' => $status?->created_at?->toJSON(),
            'text' => Str::limit(trim(html_entity_decode(strip_tags((string) $status?->caption), ENT_QUOTES)), 140),
            'position' => (int) $album->search(fn (Media $item) => $item->id === $media->id) + 1,
            'album' => max(1, $album->count()),
            'url' => $media->url(),
            'preview_url' => $media->thumbnailUrl(),
            'width' => $media->width ? (int) $media->width : null,
            'height' => $media->height ? (int) $media->height : null,
        ];
    }
}
