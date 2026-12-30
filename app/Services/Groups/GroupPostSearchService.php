<?php

namespace App\Services\Groups;

use App\Models\Group;
use App\Models\GroupPost;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Illuminate\Support\Collection;
use Laravel\Scout\Builder;
use Throwable;

class GroupPostSearchService
{
    public const SORTS = ['best', 'newest'];

    public const RANGES = ['any', 'week', 'month', 'year'];

    public const MAX_QUERY = 200;

    public const MAX_PAGE = 50;

    public const SIMILAR_WORDS = 3;

    public const SIMILAR_LIMIT = 3;

    public const MATCH_OPTION = 'group_match';

    public const MIN_OPTION = 'group_min';

    private const MAX_TERMS = 8;

    private const MAX_TERM = 64;

    private const STOP_WORDS = [
        'a', 'about', 'an', 'and', 'any', 'anyone', 'are', 'as', 'at', 'be', 'but', 'by', 'can', 'do', 'does', 'for',
        'from', 'has', 'have', 'how', 'i', 'if', 'in', 'into', 'is', 'it', 'its', 'me', 'my', 'of', 'on', 'or', 'our',
        'so', 'that', 'the', 'their', 'them', 'then', 'there', 'they', 'this', 'to', 'was', 'we', 'what', 'when', 'where',
        'which', 'who', 'why', 'will', 'with', 'you', 'your',
    ];

    public static function words(string $query): array
    {
        return preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower(mb_substr($query, 0, self::MAX_QUERY)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    public static function terms(string $query): array
    {
        $all = [];
        $kept = [];

        foreach (self::words($query) as $word) {
            $term = self::stem(mb_substr($word, 0, self::MAX_TERM));

            if (! self::long($term) || in_array($term, $all, true)) {
                continue;
            }

            $all[] = $term;

            if (! in_array($word, self::STOP_WORDS, true)) {
                $kept[] = $term;
            }
        }

        return array_slice($kept ?: $all, 0, self::MAX_TERMS);
    }

    public static function search(Group $group, string $query, array $filtered, string $sort, string $range, bool $photos, int $limit, int $page): LengthAwarePaginator
    {
        if (self::terms($query) === []) {
            return new Paginator([], 0, $limit, $page);
        }

        $since = self::since($range);

        if (! self::usesDatabase()) {
            try {
                return self::external(GroupPost::search($query), $group, $filtered, $sort, $since, $photos)->paginate($limit, 'page', $page);
            } catch (Throwable $e) {
                report($e);
            }
        }

        return self::database()->paginateUsingDatabase(
            self::internal(GroupPost::search($query), $group, $filtered, $sort, $since, $photos),
            $limit,
            'page',
            $page
        );
    }

    public static function similar(Group $group, string $text, array $filtered): Collection
    {
        $terms = self::terms($text);

        if ($terms === [] || count(self::words($text)) < self::SIMILAR_WORDS) {
            return collect();
        }

        if (! self::usesDatabase()) {
            try {
                return collect(self::external(GroupPost::search($text), $group, $filtered, 'best', null, false)
                    ->take(self::SIMILAR_LIMIT)
                    ->get()
                    ->all());
            } catch (Throwable $e) {
                report($e);
            }
        }

        $min = count($terms) <= 2 ? count($terms) : max(2, (int) ceil(count($terms) / 2));

        return collect(self::database()->get(
            self::internal(GroupPost::search($text), $group, $filtered, 'best', null, false)
                ->options([self::MATCH_OPTION => 'any', self::MIN_OPTION => $min])
                ->take(self::SIMILAR_LIMIT)
        )->all());
    }

    public static function constrain(EloquentBuilder $query, array $terms, string $operator, bool $any = false, int $min = 1, bool $rank = true): EloquentBuilder
    {
        if ($terms === []) {
            return $query->whereRaw('1 = 0');
        }

        $model = $query->getModel();
        $grammar = $query->getQuery()->getGrammar();
        $titleColumn = $model->qualifyColumn('title');
        $captionColumn = $model->qualifyColumn('caption');
        $title = $grammar->wrap($titleColumn);
        $caption = $grammar->wrap($captionColumn);
        $patterns = array_map(fn (string $term) => '%'.$term.'%', $terms);

        if ($any) {
            $hit = "(case when {$title} {$operator} ? or {$caption} {$operator} ? then 1 else 0 end)";
            $bindings = [];

            foreach ($patterns as $pattern) {
                array_push($bindings, $pattern, $pattern);
            }

            $bindings[] = max(1, min($min, count($patterns)));

            $query->whereRaw('('.implode(' + ', array_fill(0, count($patterns), $hit)).') >= ?', $bindings);
        } else {
            foreach ($patterns as $pattern) {
                $query->where(fn (EloquentBuilder $match) => $match
                    ->where($titleColumn, $operator, $pattern)
                    ->orWhere($captionColumn, $operator, $pattern));
            }
        }

        if (! $rank) {
            return $query;
        }

        $parts = [];
        $bindings = [];

        foreach ($patterns as $pattern) {
            $parts[] = "(case when {$title} {$operator} ? then 3 else 0 end) + (case when {$caption} {$operator} ? then 1 else 0 end)";
            array_push($bindings, $pattern, $pattern);
        }

        if (count($terms) > 1) {
            $phrase = '%'.implode('%', $terms).'%';
            $parts[] = "(case when {$title} {$operator} ? then 4 else 0 end) + (case when {$caption} {$operator} ? then 2 else 0 end)";
            array_push($bindings, $phrase, $phrase);
        }

        return $query
            ->orderByRaw('('.implode(' + ', $parts).') desc', $bindings)
            ->orderByDesc($model->qualifyColumn('created_at'));
    }

    private static function stem(string $word): string
    {
        if (preg_match('/^[a-z]+$/', $word) !== 1) {
            return $word;
        }

        $length = strlen($word);

        if ($length > 5 && str_ends_with($word, 'ing')) {
            return substr($word, 0, -3);
        }

        if ($length > 4 && str_ends_with($word, 'ed')) {
            return substr($word, 0, -2);
        }

        if ($length > 3 && str_ends_with($word, 's') && ! str_ends_with($word, 'ss')) {
            return substr($word, 0, -1);
        }

        return $word;
    }

    private static function long(string $term): bool
    {
        return mb_strlen($term) >= 2 || preg_match('/^[\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}]$/u', $term) === 1;
    }

    private static function usesDatabase(): bool
    {
        return (new GroupPost)->searchableUsing() instanceof GroupPostSearchEngine;
    }

    private static function database(): GroupPostSearchEngine
    {
        return app(GroupPostSearchEngine::class);
    }

    private static function internal(Builder $builder, Group $group, array $filtered, string $sort, ?CarbonImmutable $since, bool $photos): Builder
    {
        $builder->query(fn (EloquentBuilder $query) => $query
            ->where('group_id', $group->id)
            ->when(
                $photos,
                fn (EloquentBuilder $q) => $q->where('type', 'photo'),
                fn (EloquentBuilder $q) => $q->whereIn('type', GroupApiService::POST_TYPES)
            )
            ->when($since, fn (EloquentBuilder $q) => $q->where('created_at', '>=', $since))
            ->when($filtered, fn (EloquentBuilder $q) => $q->whereNotIn('profile_id', $filtered)));

        return $sort === 'newest' ? $builder->orderBy('created_at', 'desc') : $builder;
    }

    private static function external(Builder $builder, Group $group, array $filtered, string $sort, ?CarbonImmutable $since, bool $photos): Builder
    {
        $builder->where('group_id', (int) $group->id);

        if ($photos) {
            $builder->where('type', 'photo');
        } else {
            $builder->whereIn('type', GroupApiService::POST_TYPES);
        }

        if ($since) {
            $builder->where('created_at', '>=', $since->getTimestamp());
        }

        if ($sort === 'newest') {
            $builder->orderBy('created_at', 'desc');
        }

        return $builder->query(fn (EloquentBuilder $query) => $query
            ->where('group_id', $group->id)
            ->whereIn('type', GroupApiService::POST_TYPES)
            ->when($filtered, fn (EloquentBuilder $q) => $q->whereNotIn('profile_id', $filtered)));
    }

    private static function since(string $range): ?CarbonImmutable
    {
        $now = CarbonImmutable::now();

        return match ($range) {
            'week' => $now->subWeek(),
            'month' => $now->subMonth(),
            'year' => $now->subYear(),
            default => null,
        };
    }
}
