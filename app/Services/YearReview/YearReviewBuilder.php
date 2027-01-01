<?php

namespace App\Services\YearReview;

use App\Models\Collection as PostCollection;
use App\Models\CollectionItem;
use App\Models\Follower;
use App\Models\Hashtag;
use App\Models\Media;
use App\Models\Place;
use App\Models\StarterKit;
use App\Models\StarterKitItem;
use App\Models\Status;
use App\Models\StatusHashtag;
use App\Models\Story;
use App\Models\YearReview;
use App\Services\Account\AccountStatService;
use App\Services\SnowflakeService;
use App\Util\Media\ColorName;
use App\Util\Media\Palette;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class YearReviewBuilder
{
    public const int VERSION = 1;

    public const int TOP = 5;

    private const string SHARE_TAG = 'pixelfedeverycolor';

    private const int CHUNK = 500;

    private const int UNDATED_ID_LIMIT = 100_000_000_000_000_000;

    private const string PROFILE_INDEX = 'statuses_profile_id_index';

    private const int MAX_STRIPES = 300;

    private const float VIVID = 0.2;

    private const int FEW_PHOTOS = 60;

    private const int MAX_MONTH_COLORS = 40;

    private const int MAX_KEYS = 22;

    private const int MAX_COLLECTIONS = 4;

    private const int COLLECTION_COLORS = 4;

    private const int MAX_FACES = 60;

    private const int POOL = 16;

    private const int SMALL_POOL = 8;

    private const array HOURS = [
        'early_bird' => [4, 5, 6, 7, 8],
        'day_shift' => [9, 10, 11, 12, 13, 14, 15, 16],
        'golden_hour' => [17, 18, 19, 20, 21],
        'night_owl' => [22, 23, 0, 1, 2, 3],
    ];

    private readonly int $profileId;

    private readonly Carbon $from;

    private readonly Carbon $until;

    /** @var array<int, list<string>> */
    private array $colors = [];

    public function __construct(private readonly YearReview $review)
    {
        $app = (string) config('app.timezone', 'UTC');
        $this->profileId = $review->profile_id;
        $this->from = $review->startsAt()->setTimezone($app);
        $this->until = $review->endsAt()->setTimezone($app);
    }

    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        $posts = $this->posts();
        $photos = $this->photos($posts);
        $open = $posts->filter(fn (object $post) => in_array($post->scope, YearReviewPresenter::SHOWN_SCOPES, true));
        $this->progress(10);

        if ($photos->count() < YearReviewService::MIN_PHOTOS) {
            return ['totals' => $this->totals($posts, $photos)];
        }

        $this->colors = YearReviewColors::for($photos, fn (float $done) => $this->progress(10 + (int) round($done * 80)));
        $this->progress(90);

        return [
            'totals' => $this->totals($posts, $photos),
            'stripes' => $this->stripes($photos),
            'color' => $this->color($photos),
            'months' => $this->months($photos),
            'top' => $this->pool($photos, self::POOL),
            'hashtags' => $this->hashtags($open),
            'places' => $this->places($photos->filter(fn (array $photo) => $open->has($photo['post']))),
            'hours' => $this->hours($posts),
            'stories' => $this->stories(),
            'collections' => $this->collections(),
            'starter_kits' => $this->starterKits(),
            'followers' => $this->followers(),
            'keys' => $this->keys($photos),
        ];
    }

    private function progress(int $progress): void
    {
        if ($this->review->isRunning()) {
            $this->review->update(['progress' => $progress]);
        }
    }

    /**
     * @return Collection<int, object>
     */
    private function posts(): Collection
    {
        $app = (string) config('app.timezone', 'UTC');
        $zone = $this->review->timezone;
        $since = SnowflakeService::byDate($this->from->copy()->subDays(2));

        $query = AccountStatService::countedStatuses()
            ->where('profile_id', $this->profileId)
            ->where(fn ($query) => $query->where('id', '<', self::UNDATED_ID_LIMIT)->orWhere('id', '>=', $since))
            ->where('created_at', '>=', $this->from)
            ->where('created_at', '<', $this->until)
            ->whereNotIn('id', $this->shared())
            ->orderBy('created_at')
            ->orderBy('id');

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true) && Schema::hasIndex('statuses', self::PROFILE_INDEX)) {
            $query->useIndex(self::PROFILE_INDEX);
        }

        return $query
            ->toBase()
            ->get(['id', 'scope', 'is_nsfw', 'place_id', 'likes_count', 'reply_count', 'created_at'])
            ->each(function (object $post) use ($app, $zone) {
                $at = Carbon::parse($post->created_at, $app)->setTimezone($zone);
                $post->month = $at->month;
                $post->hour = $at->hour;
            })
            ->keyBy('id');
    }

    /**
     * @return Collection<int, int>
     */
    private function shared(): Collection
    {
        $tag = Hashtag::where('slug', self::SHARE_TAG)->value('id');

        return $tag
            ? StatusHashtag::where('hashtag_id', $tag)->where('profile_id', $this->profileId)->pluck('status_id')
            : collect();
    }

    /**
     * @param  Collection<int, object>  $posts
     * @return Collection<int, array<string, mixed>>
     */
    private function photos(Collection $posts): Collection
    {
        $rows = [];

        foreach ($posts->keys()->chunk(self::CHUNK) as $ids) {
            $media = Media::query()
                ->whereIn('status_id', $ids->all())
                ->where(fn ($query) => $query->where('mime', 'like', 'image/%')->orWhere('mime', 'like', 'video/%'))
                ->orderBy('order')
                ->orderBy('id')
                ->toBase()
                ->get(['id', 'status_id', 'mime', 'palette', 'blurhash', 'thumbnail_path', 'thumbnail_url', 'remote_media', DB::raw("CASE WHEN caption IS NULL OR caption = '' THEN 0 ELSE 1 END AS has_alt")]);

            foreach ($media as $item) {
                $rows[(int) $item->status_id][] = $item;
            }
        }

        $photos = [];

        foreach ($posts as $post) {
            foreach ($rows[(int) $post->id] ?? [] as $item) {
                $thumbnail = ! $item->remote_media && ($item->thumbnail_path || $item->thumbnail_url);

                $photos[] = [
                    'id' => (int) $item->id,
                    'post' => (int) $post->id,
                    'month' => (int) $post->month,
                    'likes' => (int) $post->likes_count,
                    'place' => $post->place_id ? (int) $post->place_id : null,
                    'palette' => $item->palette,
                    'blurhash' => $item->blurhash,
                    'has_thumbnail' => $thumbnail,
                    'has_alt' => (bool) $item->has_alt,
                    'showable' => in_array($post->scope, YearReviewPresenter::SHOWN_SCOPES, true)
                        && ! $post->is_nsfw
                        && ($thumbnail || str_starts_with((string) $item->mime, 'image/')),
                ];
            }
        }

        return collect($photos);
    }

    private function totals(Collection $posts, Collection $photos): array
    {
        return [
            'photos' => $photos->count(),
            'posts' => $posts->count(),
            'likes' => (int) $posts->sum('likes_count'),
            'comments' => (int) $posts->sum('reply_count'),
            'alt_text' => $photos->isEmpty() ? 0 : (int) round($photos->where('has_alt', true)->count() / $photos->count() * 100),
        ];
    }

    private function strongest(array $photo): ?string
    {
        return $this->colors[$photo['id']][0] ?? null;
    }

    private function vividness(array $photo): float
    {
        return min(self::VIVID, Palette::chroma((string) $this->strongest($photo)));
    }

    private function stripes(Collection $photos): array
    {
        $stripes = $photos->count() < self::FEW_PHOTOS
            ? $photos->flatMap(fn (array $photo) => $this->colors[$photo['id']])
            : $photos->map($this->strongest(...))->filter();

        return YearReviewColors::spread($stripes->values()->all(), self::MAX_STRIPES);
    }

    private function color(Collection $photos): ?array
    {
        $groups = $photos
            ->filter(fn (array $photo) => $this->strongest($photo) !== null)
            ->groupBy(fn (array $photo) => ColorName::of($this->strongest($photo)));

        $name = $groups
            ->map(fn (Collection $group) => $group->sum(fn (array $photo) => $this->vividness($photo)))
            ->sortDesc()
            ->keys()
            ->first();

        if ($name === null) {
            return null;
        }

        $group = $groups[$name];
        $brightest = $group->sortByDesc($this->vividness(...))->take((int) ceil($group->count() / 2));
        $months = $group->countBy('month')->sortDesc();

        return [
            'name' => $name,
            'hex' => Palette::blend($brightest->map($this->strongest(...))->all()),
            'photos' => $group->count(),
            'peak_month' => (int) $months->keys()->first(),
            'peak_photos' => (int) $months->first(),
            'pool' => $this->pool($group, self::POOL),
        ];
    }

    private function months(Collection $photos): array
    {
        $byMonth = $photos->groupBy('month');

        return array_map(function (int $month) use ($byMonth) {
            $group = $byMonth->get($month, collect());

            return [
                'photos' => $group->count(),
                'colors' => YearReviewColors::spread($group->map($this->strongest(...))->filter()->values()->all(), self::MAX_MONTH_COLORS),
            ];
        }, range(1, 12));
    }

    private function keys(Collection $photos): array
    {
        $colors = $photos->flatMap(fn (array $photo) => $this->colors[$photo['id']])->unique()->values()->all();

        return YearReviewColors::spread(ColorName::sort($colors), self::MAX_KEYS);
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $photos
     * @return list<array{0: int, 1: int}>
     */
    private function pool(Collection $photos, int $size): array
    {
        return $photos
            ->where('showable', true)
            ->unique('post')
            ->sortBy([['likes', 'desc'], ['post', 'desc']])
            ->take($size + count($this->review->hidden ?? []))
            ->map(fn (array $photo) => [$photo['post'], $photo['id']])
            ->values()
            ->all();
    }

    private function hashtags(Collection $posts): array
    {
        $counts = [];

        foreach ($posts->keys()->chunk(self::CHUNK) as $ids) {
            $rows = StatusHashtag::query()
                ->whereIn('status_id', $ids->all())
                ->groupBy('hashtag_id')
                ->selectRaw('hashtag_id, count(*) as uses')
                ->toBase()
                ->pluck('uses', 'hashtag_id');

            foreach ($rows as $id => $uses) {
                $counts[$id] = ($counts[$id] ?? 0) + (int) $uses;
            }
        }

        $allowed = [];

        foreach (array_chunk(array_keys($counts), self::CHUNK) as $ids) {
            $allowed += Hashtag::query()
                ->whereKey($ids)
                ->where('is_banned', false)
                ->where('is_nsfw', false)
                ->pluck('id', 'id')
                ->all();
        }

        $counts = array_intersect_key($counts, $allowed);
        arsort($counts);

        return [
            'total' => count($counts),
            'list' => array_map(fn (int $id) => ['id' => $id, 'posts' => $counts[$id]], array_slice(array_keys($counts), 0, self::TOP)),
        ];
    }

    private function places(Collection $photos): array
    {
        $groups = $photos->whereNotNull('place')->groupBy('place');
        $allowed = Place::query()->whereKey($groups->keys()->all())->where('status', '!=', Place::HIDDEN)->pluck('id')->flip();
        $groups = $groups->filter(fn (Collection $group, int $id) => $allowed->has($id))->sortByDesc(fn (Collection $group) => $group->count());

        return [
            'total' => $groups->count(),
            'list' => $groups->take(self::TOP)->map(fn (Collection $group, int $id) => [
                'id' => $id,
                'photos' => $group->count(),
                'pool' => $this->pool($group, self::SMALL_POOL),
            ])->values()->all(),
        ];
    }

    private function hours(Collection $posts): array
    {
        $counts = array_replace(array_fill(0, 24, 0), $posts->countBy('hour')->all());
        $posted = array_map(fn (array $hours) => array_sum(array_intersect_key($counts, array_flip($hours))), self::HOURS);
        $rates = collect(self::HOURS)->map(fn (array $hours, string $name) => $posted[$name] / count($hours));
        $name = (string) $rates->sortDesc()->keys()->first();

        return [
            'counts' => $counts,
            'name' => $name,
            'from' => self::HOURS[$name][0],
            'until' => (last(self::HOURS[$name]) + 1) % 24,
            'posts' => $posted[$name],
        ];
    }

    private function stories(): array
    {
        $stories = Story::query()
            ->where('profile_id', $this->profileId)
            ->where('local', true)
            ->where('created_at', '>=', $this->from)
            ->where('created_at', '<', $this->until);

        $top = (clone $stories)->orderByDesc('view_count')->orderByDesc('id')->first(['id', 'view_count']);

        return [
            'total' => $stories->count(),
            'top' => $top ? (int) $top->id : null,
            'views' => (int) $top?->view_count,
        ];
    }

    private function collections(): array
    {
        $made = PostCollection::query()
            ->where('profile_id', $this->profileId)
            ->whereNull('uri')
            ->where('visibility', 'public')
            ->where('created_at', '>=', $this->from)
            ->where('created_at', '<', $this->until)
            ->pluck('id');

        $sizes = CollectionItem::query()
            ->whereIn('collection_id', $made->all())
            ->groupBy('collection_id')
            ->selectRaw('collection_id, count(*) as items')
            ->toBase()
            ->pluck('items', 'collection_id')
            ->sortDesc();

        return [
            'total' => $sizes->count(),
            'list' => $sizes->take(self::MAX_COLLECTIONS)->map(fn (int|string $items, int $id) => [
                'id' => $id,
                'items' => (int) $items,
                ...$this->collectionPhotos($id),
            ])->values()->all(),
        ];
    }

    private function collectionPhotos(int $id): array
    {
        $posts = CollectionItem::query()
            ->where('collection_id', $id)
            ->orderBy('order')
            ->orderBy('id')
            ->limit(self::POOL * 2)
            ->pluck('object_id')
            ->all();

        $own = Status::query()
            ->whereKey($posts)
            ->where('profile_id', $this->profileId)
            ->whereIn('scope', YearReviewPresenter::SHOWN_SCOPES)
            ->where('is_nsfw', false)
            ->pluck('id')
            ->all();

        $photos = Media::query()
            ->whereIn('status_id', $own)
            ->where('mime', 'like', 'image/%')
            ->orderBy('order')
            ->orderBy('id')
            ->toBase()
            ->get(['id', 'status_id', 'palette', 'blurhash', 'thumbnail_path', 'thumbnail_url', 'remote_media'])
            ->unique('status_id')
            ->sortBy(fn (object $media) => array_search($media->status_id, $posts))
            ->map(fn (object $media) => [
                'id' => (int) $media->id,
                'post' => (int) $media->status_id,
                'likes' => 0,
                'palette' => $media->palette,
                'blurhash' => $media->blurhash,
                'has_thumbnail' => ! $media->remote_media && ($media->thumbnail_path || $media->thumbnail_url),
            ])
            ->values();

        $known = $photos->map(fn (array $photo) => isset($this->colors[$photo['id']]) && $photo['palette'] === null
            ? [...$photo, 'palette' => implode('', $this->colors[$photo['id']]) ?: null]
            : $photo);

        $this->colors += YearReviewColors::for($known);

        return [
            'colors' => $photos
                ->flatMap(fn (array $photo) => $this->colors[$photo['id']])
                ->unique(fn (string $hex) => ColorName::of($hex))
                ->take(self::COLLECTION_COLORS)
                ->values()
                ->all(),
            'pool' => $photos
                ->take(self::SMALL_POOL + count($this->review->hidden ?? []))
                ->map(fn (array $photo) => [$photo['post'], $photo['id']])
                ->all(),
        ];
    }

    private function starterKits(): array
    {
        $kits = StarterKit::query()
            ->where('profile_id', $this->profileId)
            ->whereNull('uri')
            ->whereNull('hidden_at')
            ->where('created_at', '>=', $this->from)
            ->where('created_at', '<', $this->until)
            ->get(['id', 'follows_count']);

        $people = StarterKitItem::query()
            ->whereIn('starter_kit_id', $kits->pluck('id')->all())
            ->where('state', StarterKitItem::STATE_ACCEPTED)
            ->where('profile_id', '!=', $this->profileId)
            ->orderBy('position')
            ->pluck('profile_id')
            ->unique()
            ->values();

        return [
            'total' => $kits->count(),
            'people' => $people->count(),
            'follows' => (int) $kits->sum('follows_count'),
            'faces' => $people->take(self::MAX_FACES)->map(fn ($id) => (int) $id)->all(),
        ];
    }

    private function followers(): array
    {
        $year = fn (string $column) => Follower::query()
            ->where($column, $this->profileId)
            ->where('created_at', '>=', $this->from)
            ->where('created_at', '<', $this->until)
            ->count();

        return ['followers' => $year('following_id'), 'following' => $year('profile_id')];
    }
}
