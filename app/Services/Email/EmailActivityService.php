<?php

namespace App\Services\Email;

use App\Models\Notification;
use App\Services\PublicContentService;
use App\Services\UserFilterService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class EmailActivityService
{
    public const array ACTIONS = ['like' => 'likes', 'comment' => 'comments', 'follow' => 'followers'];

    /**
     * @return array{likes: int, comments: int, followers: int}
     */
    public static function counts(int $profileId, Carbon $from, ?Carbon $to = null, ?int $floor = null): array
    {
        $counts = array_fill_keys(array_values(self::ACTIONS), 0);

        $totals = self::query($profileId, $from, $to, $floor)
            ->whereIn('action', array_keys(self::ACTIONS))
            ->selectRaw('action, count(*) as total')
            ->groupBy('action')
            ->pluck('total', 'action');

        foreach ($totals as $action => $total) {
            $counts[self::ACTIONS[$action]] = (int) $total;
        }

        return $counts;
    }

    /**
     * @return list<array{acct: string, url: string}>
     */
    public static function newFollowers(int $profileId, Carbon $from, Carbon $to, int $limit, ?int $floor = null): array
    {
        $excluded = array_flip(array_map('intval', UserFilterService::excluded($profileId)));
        $followers = [];

        $ids = self::query($profileId, $from, $to, $floor)
            ->where('action', 'follow')
            ->orderByDesc('id')
            ->limit($limit * 5)
            ->pluck('actor_id')
            ->map(fn ($id): int => (int) $id)
            ->unique();

        foreach ($ids as $id) {
            $account = isset($excluded[$id]) ? null : PublicContentService::account($id);

            if (! $account) {
                continue;
            }

            $followers[] = ['acct' => (string) $account['acct'], 'url' => (string) $account['url']];

            if (count($followers) === $limit) {
                break;
            }
        }

        return $followers;
    }

    public static function floor(Carbon $from): int
    {
        return (int) Notification::withTrashed()
            ->where('created_at', '>=', $from)
            ->orderBy('created_at')
            ->orderBy('id')
            ->value('id');
    }

    /**
     * @return Builder<Notification>
     */
    protected static function query(int $profileId, Carbon $from, ?Carbon $to, ?int $floor): Builder
    {
        return Notification::query()
            ->where('profile_id', $profileId)
            ->where('id', '>=', $floor ?? self::floor($from))
            ->where('created_at', '>=', $from)
            ->when($to, fn (Builder $query) => $query->where('created_at', '<', $to));
    }
}
