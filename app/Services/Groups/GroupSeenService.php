<?php

namespace App\Services\Groups;

use App\Services\AccountService;
use App\Services\UserFilterService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use stdClass;

class GroupSeenService
{
    public const CAP = 99;

    private const CACHE_KEY = 'groups:seen:v1:';

    private const CACHE_TTL = 600;

    private const SINCE = 'COALESCE(group_members.last_seen_at, group_members.approved_at, group_members.created_at)';

    public static function mark(int $gid, int $pid): int
    {
        return DB::table('group_members')
            ->where('group_id', $gid)
            ->where('profile_id', $pid)
            ->where('join_request', false)
            ->where(fn (Builder $q) => $q
                ->whereNull('last_seen_at')
                ->orWhere('last_seen_at', '<', fn (Builder $sub) => $sub
                    ->select('last_active_at')
                    ->from('groups')
                    ->where('id', $gid)))
            ->update(['last_seen_at' => now()]);
    }

    public static function markAll(int $pid): int
    {
        return DB::table('group_members')
            ->where('profile_id', $pid)
            ->where('join_request', false)
            ->update(['last_seen_at' => now()]);
    }

    /**
     * @return Collection<int, stdClass>
     */
    public static function page(int $pid, int $page, int $limit, ?string $search = null): Collection
    {
        return DB::table('group_members')
            ->join('groups', 'groups.id', '=', 'group_members.group_id')
            ->where('group_members.profile_id', $pid)
            ->where('group_members.join_request', false)
            ->whereNull('groups.status')
            ->whereNull('groups.deleted_at')
            ->when($search, fn (Builder $q) => $q->where('groups.name', 'like', '%'.addcslashes((string) $search, '%_\\').'%'))
            ->select(['groups.id', 'groups.last_active_at'])
            ->selectRaw(self::SINCE.' as seen_at')
            ->selectRaw('CASE WHEN groups.last_active_at > '.self::SINCE.' THEN 1 ELSE 0 END as fresh')
            ->orderByDesc('fresh')
            ->orderByDesc('groups.last_active_at')
            ->orderByDesc('groups.id')
            ->forPage($page, $limit + 1)
            ->get();
    }

    /**
     * @param  Collection<int, stdClass>  $rows
     * @return array<string, array{new_posts: int, more: bool, last_post_at: string|null, last_profile_id: string|null}>
     */
    public static function activity(Collection $rows, int $pid): array
    {
        $fresh = $rows->filter(fn ($row) => (int) $row->fresh === 1 && $row->seen_at !== null)
            ->keyBy(fn ($row) => (string) $row->id);

        if ($fresh->isEmpty()) {
            return [];
        }

        $keys = $fresh->map(fn ($row) => self::CACHE_KEY.$pid.':'.$row->id.':'.self::stamp($row->seen_at).':'.self::stamp($row->last_active_at));
        $cached = Cache::many($keys->values()->all());
        $result = [];
        $missing = [];

        foreach ($keys as $gid => $key) {
            if (is_array($cached[$key] ?? null)) {
                $result[$gid] = $cached[$key];
            } else {
                $missing[$gid] = (string) $fresh[$gid]->seen_at;
            }
        }

        if ($missing) {
            $counted = self::tally($missing, $pid);
            $store = [];

            foreach (array_keys($missing) as $gid) {
                $result[$gid] = $counted[$gid] ?? ['new_posts' => 0, 'more' => false, 'last_post_at' => null, 'last_profile_id' => null];
                $store[$keys[$gid]] = $result[$gid];
            }

            Cache::putMany($store, self::CACHE_TTL);
        }

        return $result;
    }

    /**
     * @param  array<int, array<string, mixed>>  $groups
     * @param  array<string, array{new_posts: int, more: bool, last_post_at: string|null, last_profile_id: string|null}>  $activity
     * @return array<int, array<string, mixed>>
     */
    public static function present(array $groups, array $activity): array
    {
        $items = array_map(function (array $group) use ($activity) {
            $row = $activity[(string) $group['id']] ?? null;
            $group['activity'] = [
                'new_posts' => $row['new_posts'] ?? 0,
                'more' => $row['more'] ?? false,
                'last_post_at' => $row['last_post_at'] ?? null,
                'last_account' => ($row['last_profile_id'] ?? null) ? (AccountService::get($row['last_profile_id'], true) ?: null) : null,
            ];

            return $group;
        }, $groups);

        $fresh = array_values(array_filter($items, fn (array $item) => $item['activity']['new_posts'] > 0));
        $quiet = array_values(array_filter($items, fn (array $item) => $item['activity']['new_posts'] === 0));

        usort($fresh, fn (array $a, array $b) => strcmp((string) $b['activity']['last_post_at'], (string) $a['activity']['last_post_at']));

        return [...$fresh, ...$quiet];
    }

    /**
     * @param  array<string, string>  $since
     * @return array<string, array{new_posts: int, more: bool, last_post_at: string|null, last_profile_id: string|null}>
     */
    private static function tally(array $since, int $pid): array
    {
        $filtered = UserFilterService::filters($pid);
        $query = null;

        foreach ($since as $gid => $at) {
            $part = DB::table('group_posts')
                ->select(['group_id', 'profile_id', 'created_at'])
                ->where('group_id', $gid)
                ->where('created_at', '>', $at)
                ->whereIn('type', GroupApiService::POST_TYPES)
                ->where('profile_id', '!=', $pid)
                ->when($filtered, fn (Builder $q) => $q->whereNotIn('profile_id', $filtered))
                ->orderByDesc('created_at')
                ->limit(self::CAP + 1);

            $query = $query ? $query->unionAll($part) : $part;
        }

        $result = [];

        foreach ($query?->get() ?? [] as $row) {
            $gid = (string) $row->group_id;
            $entry = $result[$gid] ?? ['count' => 0, 'at' => null, 'profile' => null];
            $entry['count']++;

            if ($entry['at'] === null || (string) $row->created_at > $entry['at']) {
                $entry['at'] = (string) $row->created_at;
                $entry['profile'] = $row->profile_id !== null ? (string) $row->profile_id : null;
            }

            $result[$gid] = $entry;
        }

        return array_map(fn (array $entry) => [
            'new_posts' => min($entry['count'], self::CAP),
            'more' => $entry['count'] > self::CAP,
            'last_post_at' => $entry['at'] ? CarbonImmutable::parse($entry['at'])->toAtomString() : null,
            'last_profile_id' => $entry['profile'],
        ], $result);
    }

    private static function stamp(?string $value): string
    {
        return $value ? (string) strtotime($value) : '0';
    }
}
