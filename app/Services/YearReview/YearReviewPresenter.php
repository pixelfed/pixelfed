<?php

namespace App\Services\YearReview;

use App\Models\Collection as PostCollection;
use App\Models\Hashtag;
use App\Models\Media;
use App\Models\Place;
use App\Models\Status;
use App\Models\Story;
use App\Models\YearReview;
use App\Services\AccountService;
use App\Services\Media\FocalPoint;
use App\Services\StoryShareService;
use App\Util\Media\Palette;
use Illuminate\Support\Collection;

class YearReviewPresenter
{
    public const array SHOWN_SCOPES = ['public', 'unlisted'];

    private const int COLOR_PHOTOS = 4;

    private const int MIN_MONTHS = 3;

    private const int MIN_TOP_PHOTOS = 5;

    private const int MIN_HASHTAGS = 3;

    private const int MIN_PLACES = 2;

    private const int MIN_POSTS = 10;

    private const int MIN_STORIES = 3;

    private const int MIN_FOLLOWERS = 5;

    private array $payload;

    /** @var Collection<int, Status> */
    private Collection $statuses;

    /** @var Collection<int, Media> */
    private Collection $media;

    private ?Story $story = null;

    public function __construct(private readonly YearReview $review)
    {
        $this->payload = $review->payload ?? [];
    }

    /**
     * @return array<string, mixed>
     */
    public static function none(int $year): array
    {
        return ['year' => $year, 'state' => YearReview::STATES[YearReview::STATE_NEW], 'progress' => 0];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $base = [
            'year' => $this->review->year,
            'state' => $this->review->stateName(),
            'progress' => $this->review->progress,
        ];

        if (! $this->review->isFinished()) {
            return $base;
        }

        $base += [
            'built_at' => $this->review->built_at?->toJSON(),
            'timezone' => $this->review->timezone,
            'totals' => $this->payload['totals'],
        ];

        if ($this->review->state === YearReview::STATE_TOO_FEW) {
            return $base + ['needed' => YearReviewService::MIN_PHOTOS];
        }

        $this->load();

        return $base + [
            'cards' => $this->cards(),
            'hidden' => array_values(array_filter(array_map($this->photo(...), $this->review->hidden ?? []))),
        ];
    }

    /**
     * @return array{bytes: string, mime: string}|null
     */
    public function image(int $photoId): ?array
    {
        $pair = collect(YearReviewService::photos($this->review))
            ->first(fn (array $pair) => $pair[1] === $photoId && ! YearReviewService::isHidden($this->review, $pair));

        if (! $pair) {
            return null;
        }

        $this->load();

        if ($pair[0] === 0) {
            return $this->story?->path ? StoryShareService::read($this->story->path) : null;
        }

        $media = $this->statuses->has($pair[0]) ? $this->media->get($pair[1]) : null;

        if (! $media) {
            return null;
        }

        $video = str_starts_with((string) $media->mime, 'video/');
        $path = $video ? $media->thumbnail_path : $media->media_path;
        $local = ! $media->remote_media && ! $media->cdn_url && $path ? StoryShareService::read($path) : null;

        return $local ?? StoryShareService::fetch($video ? $media->thumbnailUrl() : $media->url());
    }

    private function load(): void
    {
        $pairs = [...YearReviewService::photos($this->review), ...$this->review->hidden ?? []];

        $this->statuses = Status::query()
            ->whereKey(array_values(array_unique(array_filter(array_column($pairs, 0)))))
            ->where('profile_id', $this->review->profile_id)
            ->whereIn('scope', self::SHOWN_SCOPES)
            ->where('is_nsfw', false)
            ->get(['id', 'likes_count', 'place_id', 'created_at'])
            ->keyBy('id');

        $this->media = Media::query()
            ->whereKey(array_values(array_unique(array_column(array_filter($pairs, fn (array $pair) => $pair[0] !== 0), 1))))
            ->whereIn('status_id', $this->statuses->keys()->all())
            ->get()
            ->keyBy('id');

        $top = $this->payload['stories']['top'] ?? null;

        $this->story = $top
            ? Story::query()->where('profile_id', $this->review->profile_id)->where('type', 'photo')->find($top)
            : null;
    }

    private function photo(array $pair): ?array
    {
        [$post, $id] = $pair;
        $image = url("/api/v1.2/year-reviews/{$this->review->year}/photos/{$id}");

        if ($post === 0) {
            return $this->story?->path && (int) $this->story->id === $id
                ? ['id' => (string) $id, 'type' => 'story', 'status_id' => null, 'image_url' => $image]
                : null;
        }

        $media = $this->statuses->has($post) ? $this->media->get($id) : null;

        if (! $media) {
            return null;
        }

        return [
            'id' => (string) $media->id,
            'type' => str_starts_with((string) $media->mime, 'video/') ? 'video' : 'image',
            'status_id' => (string) $post,
            'image_url' => $image,
            'url' => $media->url(),
            'preview_url' => $media->thumbnailUrl(),
            'description' => $media->caption,
            'blurhash' => $media->blurhash,
            'width' => $media->width ? (int) $media->width : null,
            'height' => $media->height ? (int) $media->height : null,
            'focus' => FocalPoint::forApi($media),
            'colors' => Palette::split($media->palette),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function pick(array $pool, int $count): array
    {
        $photos = [];

        foreach ($pool as $pair) {
            if (count($photos) === $count) {
                break;
            }

            $photo = YearReviewService::isHidden($this->review, $pair) ? null : $this->photo($pair);

            if ($photo) {
                $photos[] = $photo;
            }
        }

        return $photos;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function cards(): array
    {
        return array_values(array_filter([
            ['type' => 'intro', 'stripes' => $this->payload['stripes']],
            $this->color(),
            $this->months(),
            $this->topPhoto(),
            $this->hashtags(),
            $this->places(),
            $this->hours(),
            $this->stories(),
            $this->collections(),
            $this->starterKits(),
            $this->followers(),
            ['type' => 'sound', 'colors' => $this->payload['keys'], 'months' => array_column($this->payload['months'], 'photos')],
            ['type' => 'receipt', 'lines' => $this->receipt()],
            ['type' => 'share', 'photos' => $this->payload['totals']['photos'], 'color' => $this->payload['color']['name'] ?? null],
        ]));
    }

    private function color(): ?array
    {
        $color = $this->payload['color'];

        return $color ? [
            'type' => 'color',
            'name' => $color['name'],
            'hex' => $color['hex'],
            'count' => $color['photos'],
            'peak_month' => $color['peak_month'],
            'peak_count' => $color['peak_photos'],
            'photos' => $this->pick($color['pool'], self::COLOR_PHOTOS),
        ] : null;
    }

    private function months(): ?array
    {
        $counts = array_column($this->payload['months'], 'photos');

        if (count(array_filter($counts)) < self::MIN_MONTHS) {
            return null;
        }

        return [
            'type' => 'months',
            'peak_month' => array_search(max($counts), $counts, true) + 1,
            'months' => array_map(fn (array $month, int $index) => [
                'month' => $index + 1,
                'count' => $month['photos'],
                'colors' => $month['colors'],
            ], $this->payload['months'], array_keys($this->payload['months'])),
        ];
    }

    private function topPhoto(): ?array
    {
        $photo = $this->payload['totals']['photos'] < self::MIN_TOP_PHOTOS ? null : ($this->pick($this->payload['top'], 1)[0] ?? null);
        $status = $photo ? $this->statuses->get((int) $photo['status_id']) : null;

        if (! $status || (int) $status->likes_count < 1) {
            return null;
        }

        $place = $status->place_id ? $this->placeNames([$status->place_id])->get($status->place_id) : null;

        return [
            'type' => 'top_photo',
            'likes' => (int) $status->likes_count,
            'posted_at' => $status->created_at?->copy()->setTimezone($this->review->timezone)->toAtomString(),
            'place' => $place ? ['id' => (string) $place->id, 'name' => $place->name, 'country' => $place->country] : null,
            'photo' => $photo,
        ];
    }

    private function hashtags(): ?array
    {
        $tags = $this->payload['hashtags'];

        if ($tags['total'] < self::MIN_HASHTAGS) {
            return null;
        }

        $names = Hashtag::query()
            ->whereKey(array_column($tags['list'], 'id'))
            ->where('is_banned', false)
            ->where('is_nsfw', false)
            ->pluck('name', 'id');

        return [
            'type' => 'hashtags',
            'total' => $tags['total'],
            'hashtags' => array_values(array_filter(array_map(fn (array $tag) => $names->has($tag['id']) ? [
                'name' => $names[$tag['id']],
                'count' => $tag['posts'],
            ] : null, $tags['list']))),
        ];
    }

    private function places(): ?array
    {
        $places = $this->payload['places'];

        if ($places['total'] < self::MIN_PLACES) {
            return null;
        }

        $names = $this->placeNames(array_column($places['list'], 'id'));

        return [
            'type' => 'places',
            'total' => $places['total'],
            'places' => array_values(array_filter(array_map(fn (array $place) => $names->has($place['id']) ? [
                'id' => (string) $place['id'],
                'name' => $names[$place['id']]->name,
                'country' => $names[$place['id']]->country,
                'count' => $place['photos'],
                'photo' => $this->pick($place['pool'], 1)[0] ?? null,
            ] : null, $places['list']))),
        ];
    }

    /**
     * @return Collection<int, Place>
     */
    private function placeNames(array $ids): Collection
    {
        return Place::query()->whereKey($ids)->where('status', '!=', Place::HIDDEN)->get(['id', 'name', 'country'])->keyBy('id');
    }

    private function hours(): ?array
    {
        $hours = $this->payload['hours'];
        $posts = $this->payload['totals']['posts'];

        return $posts < self::MIN_POSTS ? null : [
            'type' => 'hours',
            'name' => $hours['name'],
            'from' => $hours['from'],
            'until' => $hours['until'],
            'count' => $hours['posts'],
            'percent' => (int) round($hours['posts'] / $posts * 100),
            'hours' => $hours['counts'],
        ];
    }

    private function stories(): ?array
    {
        $stories = $this->payload['stories'];

        return $stories['total'] < self::MIN_STORIES ? null : [
            'type' => 'stories',
            'total' => $stories['total'],
            'top_views' => $stories['views'],
            'photo' => $this->pick([[0, (int) $stories['top']]], 1)[0] ?? null,
        ];
    }

    private function collections(): ?array
    {
        $collections = $this->payload['collections'];
        $titles = PostCollection::query()
            ->whereKey(array_column($collections['list'], 'id'))
            ->where('visibility', 'public')
            ->pluck('title', 'id');

        $list = array_values(array_filter(array_map(fn (array $collection) => $titles->has($collection['id']) ? [
            'id' => (string) $collection['id'],
            'title' => $titles[$collection['id']],
            'count' => $collection['items'],
            'colors' => $collection['colors'],
            'photo' => $this->pick($collection['pool'], 1)[0] ?? null,
        ] : null, $collections['list'])));

        return $list === [] ? null : ['type' => 'collections', 'total' => $collections['total'], 'collections' => $list];
    }

    private function starterKits(): ?array
    {
        $kits = $this->payload['starter_kits'];

        return $kits['total'] < 1 ? null : [
            'type' => 'starter_kits',
            'total' => $kits['total'],
            'people' => $kits['people'],
            'follows' => $kits['follows'],
            'avatars' => array_values(array_filter(array_map(
                fn (int $id) => AccountService::get($id, true)['avatar'] ?? null,
                $kits['faces']
            ))),
        ];
    }

    private function followers(): ?array
    {
        $followers = $this->payload['followers'];

        return $followers['followers'] < self::MIN_FOLLOWERS ? null : ['type' => 'followers', ...$followers];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function receipt(): array
    {
        $tag = $this->payload['hashtags']['list'][0] ?? null;
        $name = $tag ? Hashtag::query()->whereKey($tag['id'])->where('is_banned', false)->where('is_nsfw', false)->value('name') : null;

        $lines = [
            ['key' => 'photos', 'value' => $this->payload['totals']['photos']],
            ['key' => 'likes', 'value' => $this->payload['totals']['likes']],
            ['key' => 'comments', 'value' => $this->payload['totals']['comments']],
            ['key' => 'stories', 'value' => $this->payload['stories']['total']],
            ['key' => 'collections', 'value' => $this->payload['collections']['total']],
            ['key' => 'starter_kits', 'value' => $this->payload['starter_kits']['total']],
            ['key' => 'places', 'value' => $this->payload['places']['total']],
            ['key' => 'followers', 'value' => $this->payload['followers']['followers']],
            ['key' => 'hashtag', 'name' => $name, 'value' => $name ? $tag['posts'] : 0],
            ['key' => 'alt_text', 'value' => $this->payload['totals']['alt_text']],
        ];

        return array_values(array_filter($lines, fn (array $line) => $line['value'] > 0));
    }
}
