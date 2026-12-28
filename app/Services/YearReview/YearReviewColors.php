<?php

namespace App\Services\YearReview;

use App\Models\Media;
use App\Util\Blurhash\Blurhash as BlurhashEngine;
use App\Util\Media\Blurhash;
use App\Util\Media\Palette;
use Closure;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Throwable;

class YearReviewColors
{
    private const int MOST_LIKED = 50;

    private const int CHUNK = 50;

    private const int CONCURRENCY = 10;

    private const int TIMEOUT = 5;

    private const int MAX_BYTES = 4_000_000;

    private const int BLURHASH_SIZE = 16;

    /**
     * @param  Collection<int, array<string, mixed>>  $photos
     * @return array<int, list<string>>
     */
    public static function for(Collection $photos, ?Closure $progress = null): array
    {
        $colors = $photos->mapWithKeys(fn (array $photo) => [$photo['id'] => Palette::split($photo['palette'])])->all();
        $missing = $photos->filter(fn (array $photo) => $photo['palette'] === null && $photo['has_thumbnail']);
        $chunks = self::choose($missing)->chunk(self::CHUNK);

        foreach ($chunks as $index => $ids) {
            $found = self::read($ids->values()->all());
            self::save($found);

            foreach ($found as $id => $palette) {
                $colors[$id] = Palette::split($palette);
            }

            if ($progress) {
                $progress(($index + 1) / $chunks->count());
            }
        }

        foreach ($photos as $photo) {
            if ($colors[$photo['id']] === []) {
                $colors[$photo['id']] = Palette::split(self::fromBlurhash($photo['blurhash']));
            }
        }

        return $colors;
    }

    public static function limit(): int
    {
        return max(0, (int) config('pixelfed.year_review.max_thumbnails', 1000));
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $photos
     * @return Collection<int, int>
     */
    private static function choose(Collection $photos): Collection
    {
        $limit = self::limit();
        $photos = $photos->values();

        if ($photos->count() <= $limit) {
            return $photos->pluck('id');
        }

        $liked = $photos->sortByDesc('likes')->take(min($limit, self::MOST_LIKED))->pluck('id');
        $rest = $photos->pluck('id')->diff($liked)->values()->all();

        return $liked->concat(self::spread($rest, $limit - $liked->count()))->values();
    }

    public static function spread(array $items, int $count): array
    {
        $total = count($items);

        if ($total <= $count) {
            return array_values($items);
        }

        $items = array_values($items);

        return array_map(fn (int $index) => $items[intdiv($index * $total, $count)], array_keys(array_fill(0, max(0, $count), true)));
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    private static function read(array $ids): array
    {
        $palettes = [];
        $urls = [];

        foreach (Media::query()->whereKey($ids)->get() as $media) {
            $bytes = self::fromDisk($media);

            if ($bytes !== null) {
                $palettes[$media->id] = self::palette($bytes);

                continue;
            }

            $url = $media->thumbnailUrl();

            if (str_starts_with($url, 'http') && ! str_starts_with($url, rtrim((string) config('app.url'), '/').'/')) {
                $urls[$media->id] = $url;
            }
        }

        if ($urls !== []) {
            foreach (self::download($urls) as $id => $bytes) {
                $palettes[$id] = self::palette($bytes);
            }
        }

        return array_filter($palettes);
    }

    private static function fromDisk(Media $media): ?string
    {
        $disk = (string) config('filesystems.default');

        if (! $media->thumbnail_path || config("filesystems.disks.{$disk}.driver") !== 'local') {
            return null;
        }

        try {
            return Storage::disk($disk)->get($media->thumbnail_path);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param  array<int, string>  $urls
     * @return array<int, string>
     */
    private static function download(array $urls): array
    {
        $responses = Http::pool(function (Pool $pool) use ($urls) {
            foreach ($urls as $id => $url) {
                $pool->as((string) $id)
                    ->connectTimeout(self::TIMEOUT)
                    ->timeout(self::TIMEOUT)
                    ->withoutRedirecting()
                    ->get($url);
            }
        }, self::CONCURRENCY);

        $files = [];

        foreach ($responses as $id => $response) {
            if (! $response instanceof Response || ! $response->successful()) {
                continue;
            }

            $bytes = $response->body();

            if ($bytes !== '' && strlen($bytes) <= self::MAX_BYTES) {
                $files[(int) $id] = $bytes;
            }
        }

        return $files;
    }

    private static function palette(string $bytes): ?string
    {
        return Palette::fromPixels(Blurhash::pixelsFromBinary($bytes));
    }

    private static function fromBlurhash(?string $hash): ?string
    {
        if (! $hash || $hash === Blurhash::DEFAULT_HASH) {
            return null;
        }

        try {
            return Palette::fromPixels(BlurhashEngine::decode($hash, self::BLURHASH_SIZE, self::BLURHASH_SIZE));
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param  array<int, string>  $palettes
     */
    private static function save(array $palettes): void
    {
        if ($palettes === []) {
            return;
        }

        $cases = collect($palettes)
            ->map(fn (string $palette, int $id) => 'WHEN id = '.$id." THEN '".$palette."'")
            ->implode(' ');

        Media::query()
            ->whereKey(array_keys($palettes))
            ->toBase()
            ->update(['palette' => DB::raw('CASE '.$cases.' ELSE palette END')]);
    }
}
