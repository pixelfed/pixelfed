<?php

namespace App\Services\Groups;

use App\Models\Group;
use App\Models\GroupDiscoverHide;
use App\Models\GroupMember;
use App\Models\GroupPost;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class GroupDiscoverService
{
    const WINDOW_DAYS = 7;

    const RECENT_DAYS = 30;

    const TTL = 600;

    const POOL = 300;

    const SCOPES = ['here', 'elsewhere'];

    const RANKINGS = ['posts', 'members'];

    /**
     * @return array<int, array{id: string, name: string, slug: string, count: int}>
     */
    public static function topics(): array
    {
        $counts = Cache::remember(GroupApiService::key('discover:topics'), self::TTL, fn () => Group::query()
            ->whereNull('status')
            ->where('local', true)
            ->where('discoverable', true)
            ->whereNotNull('category_id')
            ->groupBy('category_id')
            ->selectRaw('category_id, count(*) as total')
            ->pluck('total', 'category_id')
            ->map(fn ($total) => (int) $total)
            ->all());

        return collect(GroupApiService::categories())
            ->map(fn (array $category, int $index) => [
                'id' => (string) $category['id'],
                'name' => (string) $category['name'],
                'slug' => (string) $category['slug'],
                'count' => (int) ($counts[(int) $category['id']] ?? 0),
                'order' => $index,
            ])
            ->filter(fn (array $category) => $category['count'] > 0)
            ->sortBy([['count', 'desc'], ['order', 'asc']])
            ->map(fn (array $category) => [
                'id' => $category['id'],
                'name' => $category['name'],
                'slug' => $category['slug'],
                'count' => $category['count'],
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<int, array{id: int, posts: int, members: int, total: int}>
     */
    public static function weekly(string $scope, string $by): array
    {
        $scope = in_array($scope, self::SCOPES, true) ? $scope : 'here';
        $by = in_array($by, self::RANKINGS, true) ? $by : 'posts';

        return Cache::remember(GroupApiService::key('discover:weekly:'.$scope.':'.$by), self::TTL, function () use ($scope, $by) {
            $local = $scope === 'here';
            $since = now()->subDays(self::WINDOW_DAYS);

            $posts = self::counted(
                GroupPost::query()
                    ->join('groups', 'groups.id', '=', 'group_posts.group_id')
                    ->where('group_posts.created_at', '>=', $since)
                    ->whereIn('group_posts.type', GroupApiService::POST_TYPES),
                'group_posts.group_id',
                $local
            );

            $members = self::counted(
                self::joins($local)->where('group_members.created_at', '>=', $since),
                'group_members.group_id',
                $local
            );

            $totals = self::counted(self::joins($local), 'group_members.group_id', $local);

            $ids = $posts->keys()->merge($members->keys())->merge($totals->keys())->map(fn ($id) => (int) $id)->unique()->values();
            $missing = $ids->reject(fn (int $id) => $totals->has($id))->all();

            if ($missing) {
                $totals = $totals->union(self::counted(self::joins($local)->whereIn('group_members.group_id', $missing), 'group_members.group_id', $local, count($missing)));
            }

            $other = $by === 'posts' ? 'members' : 'posts';

            return $ids
                ->map(fn (int $id) => [
                    'id' => $id,
                    'posts' => (int) ($posts[$id] ?? 0),
                    'members' => (int) ($members[$id] ?? 0),
                    'total' => (int) ($totals[$id] ?? 0),
                ])
                ->sortBy([[$by, 'desc'], [$other, 'desc'], ['total', 'desc'], ['id', 'desc']])
                ->take(self::POOL)
                ->values()
                ->all();
        });
    }

    /**
     * @return array<int, int>
     */
    public static function excluded(?int $pid, bool $joined = true): array
    {
        if (! $pid) {
            return [];
        }

        $mine = $joined
            ? GroupMember::query()->where('profile_id', $pid)->where('join_request', false)->pluck('group_id')->map(fn ($id) => (int) $id)->all()
            : [];

        return array_values(array_unique([...self::hidden($pid), ...$mine]));
    }

    /**
     * @return array<int, int>
     */
    public static function hidden(int $pid): array
    {
        return Cache::remember(self::hiddenKey($pid), 86400, fn () => GroupDiscoverHide::query()
            ->where('profile_id', $pid)
            ->pluck('group_id')
            ->map(fn ($id) => (int) $id)
            ->all());
    }

    public static function hide(int $pid, int $groupId): void
    {
        GroupDiscoverHide::query()->firstOrCreate(['profile_id' => $pid, 'group_id' => $groupId]);
        Cache::forget(self::hiddenKey($pid));
    }

    public static function unhide(int $pid, int $groupId): void
    {
        GroupDiscoverHide::query()->where('profile_id', $pid)->where('group_id', $groupId)->delete();
        Cache::forget(self::hiddenKey($pid));
    }

    public static function forgetGroup(int $groupId): void
    {
        GroupDiscoverHide::query()
            ->where('group_id', $groupId)
            ->pluck('profile_id')
            ->each(fn ($pid) => Cache::forget(self::hiddenKey((int) $pid)));

        GroupDiscoverHide::query()->where('group_id', $groupId)->delete();
    }

    /**
     * @return Builder<GroupPost>
     */
    public static function recentPosts(): Builder
    {
        return GroupPost::query()
            ->selectRaw('count(*)')
            ->whereColumn('group_posts.group_id', 'groups.id')
            ->where('group_posts.created_at', '>=', now()->subDays(self::WINDOW_DAYS))
            ->whereIn('group_posts.type', GroupApiService::POST_TYPES);
    }

    /**
     * @return Builder<GroupMember>
     */
    protected static function joins(bool $local): Builder
    {
        return GroupMember::query()
            ->join('groups', 'groups.id', '=', 'group_members.group_id')
            ->where('group_members.join_request', false)
            ->when(! $local, fn (Builder $query) => $query->where('group_members.local_profile', true));
    }

    /**
     * @param  Builder<GroupPost>|Builder<GroupMember>  $query
     * @return Collection<int, int>
     */
    protected static function counted(Builder $query, string $column, bool $local, int $limit = self::POOL): Collection
    {
        $query->whereNull('groups.status')
            ->whereNull('groups.deleted_at')
            ->where('groups.local', $local)
            ->where('groups.discoverable', true);

        if (! $local) {
            $query->whereExists(fn (QueryBuilder $exists) => $exists
                ->selectRaw('1')
                ->from('group_members as locals')
                ->whereColumn('locals.group_id', 'groups.id')
                ->where('locals.local_profile', true)
                ->where('locals.join_request', false));
        }

        return $query
            ->groupBy($column)
            ->orderByRaw('count(*) desc')
            ->limit($limit)
            ->selectRaw($column.' as gid, count(*) as total')
            ->pluck('total', 'gid')
            ->mapWithKeys(fn ($total, $gid) => [(int) $gid => (int) $total]);
    }

    protected static function hiddenKey(int $pid): string
    {
        return GroupApiService::key('discover:hidden:'.$pid);
    }
}
