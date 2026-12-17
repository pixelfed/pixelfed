<?php

namespace App\Services;

use App\Models\Follower;
use App\Models\StarterKit;
use App\Models\StarterKitItem;
use App\Services\Federation\FederationPolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class StarterKitBrowseService
{
    public const array SCOPES = ['local', 'remote'];

    public const array SORTS = ['popular', 'new'];

    public const int PAGE = 12;

    public const int SHELF = 3;

    public const int TOPICS = 12;

    public const int LANGUAGES = 20;

    public static function remoteEnabled(): bool
    {
        return RemoteStarterKitService::enabled();
    }

    /**
     * @return Builder<StarterKit>
     */
    public static function query(?int $viewerId, ?string $scope): Builder
    {
        $query = StarterKit::query()
            ->with('profile')
            ->select('starter_kits.*')
            ->join('profiles', 'profiles.id', '=', 'starter_kits.profile_id')
            ->where('starter_kits.discoverable', true)
            ->whereNull('starter_kits.hidden_at')
            ->whereNull('profiles.status')
            ->whereNull('profiles.deleted_at')
            ->whereExists(fn ($q) => $q->selectRaw('1')
                ->from('starter_kit_items')
                ->whereColumn('starter_kit_items.starter_kit_id', 'starter_kits.id')
                ->where('starter_kit_items.state', StarterKitItem::STATE_ACCEPTED));

        $remote = self::remoteEnabled();

        if ($scope === 'local' || ($scope === null && ! $remote)) {
            $query->whereNull('starter_kits.uri')->whereNull('profiles.domain');
        } elseif ($scope === 'remote') {
            $remote ? self::remoteOnly($query) : $query->whereRaw('1 = 0');
        } else {
            $query->where(function ($q) {
                $q->where(fn ($local) => $local->whereNull('starter_kits.uri')->whereNull('profiles.domain'))
                    ->orWhere(fn ($other) => self::remoteOnly($other));
            });
        }

        $hidden = self::hiddenOwners($viewerId);

        if ($hidden !== []) {
            $query->whereNotIn('starter_kits.profile_id', $hidden);
        }

        return $query;
    }

    /**
     * @param  Builder<StarterKit>  $query
     */
    public static function remoteOnly(Builder $query): void
    {
        $blocked = array_values(array_unique([
            ...RemoteStarterKitService::blockedDomains(),
            ...array_map('strtolower', FederationPolicy::bannedDomains()),
        ]));

        $query->whereNotNull('starter_kits.uri')
            ->whereNotNull('profiles.domain')
            ->where('starter_kits.opens_count', '>', 0)
            ->when($blocked !== [], fn ($q) => $q->whereNotIn('starter_kits.domain', $blocked));
    }

    /**
     * @param  Builder<StarterKit>  $query
     * @param  list<string>  $languages
     */
    public static function inLanguages(Builder $query, array $languages): void
    {
        if ($languages === []) {
            return;
        }

        $query->where(function ($q) use ($languages) {
            $q->whereNull('starter_kits.language')->orWhereIn('starter_kits.language', $languages);

            foreach ($languages as $language) {
                $q->orWhere('starter_kits.language', 'like', $language.'-%');
            }
        });
    }

    /**
     * @param  Builder<StarterKit>  $query
     */
    public static function matching(Builder $query, string $term): void
    {
        $operator = db_is_pgsql() ? 'ilike' : 'like';
        $contains = '%'.CollectionSearchService::escape($term).'%';

        $query->where(function ($q) use ($operator, $contains) {
            $q->whereRaw("starter_kits.name {$operator} ? escape '!'", [$contains])
                ->orWhereRaw("starter_kits.description {$operator} ? escape '!'", [$contains])
                ->orWhereRaw("starter_kits.topic {$operator} ? escape '!'", [$contains]);
        });
    }

    /**
     * @param  Builder<StarterKit>  $query
     */
    public static function sorted(Builder $query, string $sort, ?string $term = null): void
    {
        if ($term !== null && $term !== '') {
            $operator = db_is_pgsql() ? 'ilike' : 'like';
            $prefix = CollectionSearchService::escape($term).'%';
            $query->orderByRaw('case when starter_kits.uri is null then 0 else 1 end')
                ->orderByRaw("case when starter_kits.name {$operator} ? escape '!' then 0 else 1 end", [$prefix]);
        }

        if ($sort === 'new') {
            $query->orderByDesc('starter_kits.created_at')->orderByDesc('starter_kits.id');

            return;
        }

        $query->orderByDesc('starter_kits.follows_count')
            ->orderByDesc('starter_kits.opens_count')
            ->orderByDesc('starter_kits.id');
    }

    /**
     * @param  array{scope?: string|null, sort?: string|null, topic?: string|null, q?: string|null, languages?: list<string>, following?: bool, shelves?: bool, offset?: int, limit?: int}  $options
     * @return array{data: list<array<string, mixed>>, next_offset: int|null}
     */
    public static function browse(?int $viewerId, array $options): array
    {
        $limit = max(1, min((int) ($options['limit'] ?? self::PAGE), 40));
        $offset = max(0, (int) ($options['offset'] ?? 0));
        $term = trim((string) ($options['q'] ?? ''));
        $topic = self::topic($options['topic'] ?? null);
        $query = self::query($viewerId, $options['scope'] ?? 'local');

        self::inLanguages($query, $options['languages'] ?? []);

        if ($topic !== null) {
            $query->whereRaw('lower(starter_kits.topic) = ?', [mb_strtolower($topic)]);
        }

        if ($term !== '') {
            self::matching($query, $term);
        }

        if (! empty($options['following'])) {
            $viewerId ? $query->whereIn('starter_kits.profile_id', self::followingQuery($viewerId)) : $query->whereRaw('1 = 0');
        } elseif (! empty($options['shelves'])) {
            $picks = StarterKitPickService::ids();

            if ($picks !== []) {
                $query->whereNotIn('starter_kits.id', $picks);
            }

            if ($viewerId) {
                $query->whereNotIn('starter_kits.profile_id', self::followingQuery($viewerId));
            }
        }

        self::sorted($query, ($options['sort'] ?? 'popular') === 'new' ? 'new' : 'popular', $term);

        $rows = $query->offset($offset)->limit($limit)->get();

        return [
            'data' => self::cards($rows, $viewerId),
            'next_offset' => $rows->count() === $limit ? $offset + $limit : null,
        ];
    }

    /**
     * @param  list<string>  $languages
     * @return array{picks: list<array<string, mixed>>, following: list<array<string, mixed>>, following_more: bool, topics: list<string>}
     */
    public static function explore(?int $viewerId, string $scope, array $languages): array
    {
        $out = ['picks' => [], 'following' => [], 'following_more' => false, 'topics' => self::topics($viewerId, $scope, $languages)];

        if ($scope !== 'local') {
            return $out;
        }

        $picks = StarterKitPickService::kits()
            ->filter(fn (StarterKit $kit) => $kit->discoverable && ! $kit->isRemote() && self::speaks($kit, $languages))
            ->values();
        $out['picks'] = self::cards($picks, $viewerId);

        if ($viewerId) {
            $query = self::query($viewerId, 'local')->whereIn('starter_kits.profile_id', self::followingQuery($viewerId));
            self::inLanguages($query, $languages);

            $ids = StarterKitPickService::ids();

            if ($ids !== []) {
                $query->whereNotIn('starter_kits.id', $ids);
            }

            $rows = $query->orderByDesc('starter_kits.created_at')->orderByDesc('starter_kits.id')->limit(self::SHELF + 1)->get();
            $out['following'] = self::cards($rows->take(self::SHELF), $viewerId);
            $out['following_more'] = $rows->count() > self::SHELF;
        }

        return $out;
    }

    /**
     * @param  list<string>  $languages
     * @return list<string>
     */
    public static function topics(?int $viewerId, string $scope, array $languages): array
    {
        $query = self::query($viewerId, $scope)->whereNotNull('starter_kits.topic');
        self::inLanguages($query, $languages);

        $counts = [];
        $names = [];

        foreach ($query->limit(500)->orderByDesc('starter_kits.follows_count')->pluck('starter_kits.topic') as $topic) {
            $key = mb_strtolower((string) $topic);
            $counts[$key] = ($counts[$key] ?? 0) + 1;
            $names[$key] ??= (string) $topic;
        }

        arsort($counts);

        return array_values(array_map(fn (string $key) => $names[$key], array_slice(array_keys($counts), 0, self::TOPICS)));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function search(string $term, int $viewerId, int $limit, int $offset): array
    {
        $term = trim($term);

        if ($term === '' || ! CollectionSearchService::searchable($term)) {
            return [];
        }

        $query = self::query($viewerId, null);
        self::matching($query, $term);
        self::sorted($query, 'popular', $term);

        return self::cards($query->offset(max(0, $offset))->limit(max(1, min($limit, 40)))->get(), $viewerId);
    }

    /**
     * @param  Collection<int, StarterKit>  $kits
     * @return list<array<string, mixed>>
     */
    public static function cards(Collection $kits, ?int $viewerId): array
    {
        return $kits
            ->filter(fn (StarterKit $kit) => StarterKitService::canView($kit, $viewerId))
            ->map(fn (StarterKit $kit) => [
                ...StarterKitService::summary($kit, $viewerId),
                'account' => AccountService::get($kit->profile_id, true),
            ])
            ->filter(fn (array $card) => ($card['faces'] ?? []) !== [])
            ->values()
            ->all();
    }

    public static function topic(mixed $value): ?string
    {
        $topic = ltrim(trim(is_string($value) ? $value : ''), '#');

        return $topic !== '' && mb_strlen($topic) <= 100 && preg_match('/^[\p{L}\p{N}_]+$/u', $topic) ? $topic : null;
    }

    /**
     * @return list<string>
     */
    public static function languages(mixed $value): array
    {
        $list = is_array($value) ? $value : explode(',', (string) $value);
        $out = [];

        foreach ($list as $code) {
            $base = strtolower(explode('-', trim((string) $code))[0]);

            if (preg_match('/^[a-z]{2,3}$/', $base) && ! in_array($base, $out, true)) {
                $out[] = $base;
            }
        }

        return array_slice($out, 0, self::LANGUAGES);
    }

    /**
     * @param  list<string>  $languages
     */
    protected static function speaks(StarterKit $kit, array $languages): bool
    {
        if ($languages === [] || $kit->language === null) {
            return true;
        }

        return in_array(strtolower(explode('-', $kit->language)[0]), $languages, true);
    }

    /**
     * @return Builder<Follower>
     */
    protected static function followingQuery(int $viewerId): Builder
    {
        return Follower::query()->select('following_id')->where('profile_id', $viewerId);
    }

    /**
     * @return list<int>
     */
    protected static function hiddenOwners(?int $viewerId): array
    {
        if (! $viewerId) {
            return [];
        }

        $ids = array_map('intval', UserFilterService::filters($viewerId));

        foreach (UserFilterService::searchExcludedProfileIds($viewerId) as $id) {
            $ids[] = (int) $id;
        }

        return array_values(array_unique(array_filter($ids, fn (int $id) => $id !== $viewerId)));
    }
}
