<?php

namespace App\Services;

use App\Http\Controllers\Api\V1Dot2\Admin\EmojiController;
use App\Jobs\CustomEmojiPipeline\CustomEmojiStorageJob;
use App\Models\CustomEmoji;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

class CustomEmojiMaintenanceService
{
    public const ACTIONS = ['scan', 'move', 'merge', 'clear', 'remove', 'webp'];

    public const RUN_KEY = 'pf:admin:emoji:storage-run';

    public const SUMMARY_KEY = 'pf:admin:emoji:storage-summary';

    public const BATCH = 100;

    public const STALE_HOURS = 6;

    /**
     * @return array<string, mixed>
     */
    public static function summary(): array
    {
        return Cache::remember(self::SUMMARY_KEY, 60, function () {
            $localDisk = CustomEmojiStorageService::localDisk();
            $locations = [];
            $hashes = [];
            $servers = [];
            $emoji = 0;
            $unscanned = 0;

            CustomEmoji::query()
                ->whereNotNull('media_path')
                ->select(['id', 'disk', 'media_path', 'size', 'uri', 'domain', 'hash'])
                ->lazyById(2000)
                ->each(function (CustomEmoji $row) use ($localDisk, &$locations, &$hashes, &$servers, &$emoji, &$unscanned) {
                    $emoji++;
                    $disk = CustomEmojiStorageService::diskName($row->disk);
                    $key = $disk.'|'.$row->media_path;
                    $here = $row->uri === null;

                    if (! isset($locations[$key])) {
                        $locations[$key] = [
                            'cloud' => $disk !== $localDisk,
                            'size' => (int) $row->size,
                            'here' => $here,
                            'emoji' => 0,
                            'webp' => CustomEmojiStorageService::isWebp($row->media_path),
                        ];
                    }

                    $locations[$key]['emoji']++;
                    $locations[$key]['here'] = $locations[$key]['here'] || $here;
                    $locations[$key]['size'] = max($locations[$key]['size'], (int) $row->size);

                    if ($row->hash) {
                        $hashes[$row->hash][$key] = (int) $row->size;
                    } else {
                        $unscanned++;
                    }

                    if (! $here) {
                        $domain = (string) $row->domain;
                        $servers[$domain] ??= ['domain' => $domain, 'emoji' => 0, 'bytes' => 0];
                        $servers[$domain]['emoji']++;
                        $servers[$domain]['bytes'] += (int) $row->size;
                    }
                });

            $side = fn (bool $cloud) => [
                'files' => count(array_filter($locations, fn ($l) => $l['cloud'] === $cloud)),
                'files_here' => count(array_filter($locations, fn ($l) => $l['cloud'] === $cloud && $l['here'])),
                'emoji' => array_sum(array_map(fn ($l) => $l['cloud'] === $cloud ? $l['emoji'] : 0, $locations)),
            ];

            $groups = 0;
            $extra = 0;
            $freed = 0;

            foreach ($hashes as $places) {
                if (count($places) > 1) {
                    $groups++;
                    $extra += count($places) - 1;
                    $freed += array_sum($places) - max($places);
                }
            }

            usort($servers, fn ($a, $b) => [$b['emoji'], $a['domain']] <=> [$a['emoji'], $b['domain']]);
            $other = array_filter($locations, fn ($l) => ! $l['webp']);

            return [
                'emoji' => $emoji,
                'files' => count($locations),
                'bytes' => array_sum(array_column($locations, 'size')),
                'local' => $side(false),
                'cloud' => $side(true),
                'unscanned' => $unscanned,
                'duplicates' => ['groups' => $groups, 'files' => $extra, 'bytes' => $freed],
                'not_webp' => [
                    'remote' => count(array_filter($other, fn ($l) => ! $l['here'])),
                    'all' => count($other),
                ],
                'remote' => [
                    'emoji' => array_sum(array_column($servers, 'emoji')),
                    'servers' => count($servers),
                    'list' => array_slice($servers, 0, 200),
                ],
            ];
        });
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function run(): ?array
    {
        $run = Cache::get(self::RUN_KEY);

        return is_array($run) ? $run : null;
    }

    public static function busy(): bool
    {
        $run = self::run();

        if (! $run || ($run['state'] ?? null) !== 'running') {
            return false;
        }

        return now()->subHours(self::STALE_HOURS)->lt((string) ($run['updated_at'] ?? $run['started_at'] ?? now()->toJSON()));
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public static function start(string $action, array $params = []): array
    {
        $run = [
            'id' => (string) Str::uuid(),
            'action' => $action,
            'params' => $params,
            'state' => 'running',
            'total' => self::total($action, $params),
            'done' => 0,
            'failed' => 0,
            'kept' => 0,
            'failed_names' => [],
            'cursor' => null,
            'started_at' => now()->toJSON(),
            'updated_at' => now()->toJSON(),
            'finished_at' => null,
            'delete_at' => null,
        ];

        Cache::forever(self::RUN_KEY, $run);
        CustomEmojiStorageJob::dispatch($run['id']);

        return $run;
    }

    public static function dismiss(): void
    {
        if (! self::busy()) {
            Cache::forget(self::RUN_KEY);
        }
    }

    public static function fail(string $runId): void
    {
        $run = self::run();

        if ($run && $run['id'] === $runId && $run['state'] === 'running') {
            $run['state'] = 'failed';
            $run['finished_at'] = now()->toJSON();
            $run['updated_at'] = now()->toJSON();
            Cache::forever(self::RUN_KEY, $run);
            self::refresh();
        }
    }

    public static function step(string $runId): bool
    {
        $run = self::run();

        if (! $run || $run['id'] !== $runId || $run['state'] !== 'running') {
            return false;
        }

        $more = match ($run['action']) {
            'scan' => self::scanStep($run),
            'move' => self::moveStep($run),
            'merge' => self::mergeStep($run),
            'clear', 'remove' => self::clearStep($run),
            'webp' => self::webpStep($run),
            default => false,
        };

        $run['updated_at'] = now()->toJSON();

        if (! $more) {
            $run['state'] = 'done';
            $run['finished_at'] = now()->toJSON();
            $run['total'] = max((int) $run['total'], (int) $run['done'] + (int) $run['failed']);

            if (in_array($run['action'], ['move', 'merge', 'clear', 'remove', 'webp'], true)) {
                $run['delete_at'] = now()->addHours(CustomEmojiStorageService::GRACE_HOURS)->toJSON();
            }
        }

        $current = self::run();

        if (! $current || $current['id'] !== $runId) {
            return false;
        }

        Cache::forever(self::RUN_KEY, $run);
        self::refresh();

        return $more;
    }

    public static function refresh(): void
    {
        Cache::forget(self::SUMMARY_KEY);
        Cache::forget('pf:custom_emoji');
        Cache::forget(EmojiController::STATS_KEY);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    protected static function total(string $action, array $params): int
    {
        return match ($action) {
            'scan' => CustomEmoji::query()->whereNull('hash')->whereNotNull('media_path')->count(),
            'move' => self::moveQuery($params)->count(),
            'merge' => (int) self::summary()['duplicates']['groups'],
            'clear' => CustomEmoji::query()->whereNotNull('uri')->count(),
            'remove' => CustomEmoji::query()->whereNotNull('uri')->whereIn('domain', (array) ($params['domains'] ?? []))->count(),
            'webp' => self::webpQuery($params)->count(),
            default => 0,
        };
    }

    /**
     * @param  array<string, mixed>  $run
     */
    protected static function scanStep(array &$run): bool
    {
        $query = CustomEmoji::query()->whereNull('hash')->whereNotNull('media_path');

        if ($run['cursor']) {
            $query->where('id', '>', (int) $run['cursor']);
        }

        /** @var EloquentCollection<int, CustomEmoji> $rows */
        $rows = $query->orderBy('id')->limit(self::BATCH)->get();

        foreach ($rows as $row) {
            $run['cursor'] = $row->id;
            $bytes = CustomEmojiStorageService::read($row->disk, $row->media_path);
            $info = $bytes ? @getimagesizefromstring($bytes) : false;

            if (! $bytes) {
                self::failed($run, $row);

                continue;
            }

            $row->forceFill([
                'hash' => hash('sha256', $bytes),
                'size' => strlen($bytes),
                'width' => is_array($info) ? min(65535, (int) $info[0]) : null,
                'height' => is_array($info) ? min(65535, (int) $info[1]) : null,
            ])->saveQuietly();

            $run['done']++;
        }

        return $rows->count() === self::BATCH;
    }

    /**
     * @param  array<string, mixed>  $params
     * @return Builder<CustomEmoji>
     */
    protected static function moveQuery(array $params): Builder
    {
        $target = ($params['to'] ?? 'cloud') === 'cloud' ? CustomEmojiStorageService::cloudDisk() : CustomEmojiStorageService::localDisk();
        $local = CustomEmojiStorageService::localDisk();
        $query = CustomEmoji::query()->whereNotNull('media_path');

        if (($params['scope'] ?? 'local') === 'local') {
            $query->whereNull('uri');
        }

        if ($target === $local) {
            $query->whereNotNull('disk')->where('disk', '!=', $local);
        } else {
            $query->where(fn ($w) => $w->whereNull('disk')->orWhere('disk', '!=', $target));
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>  $run
     */
    protected static function moveStep(array &$run): bool
    {
        $params = (array) $run['params'];
        $target = ($params['to'] ?? 'cloud') === 'cloud' ? CustomEmojiStorageService::cloudDisk() : CustomEmojiStorageService::localDisk();
        $query = self::moveQuery($params);

        if ($run['cursor']) {
            $query->where('id', '>', (int) $run['cursor']);
        }

        /** @var EloquentCollection<int, CustomEmoji> $rows */
        $rows = $query->orderBy('id')->limit(self::BATCH)->get();

        foreach ($rows as $row) {
            $run['cursor'] = $row->id;

            if (! self::copyTo($row, $target)) {
                self::failed($run, $row);

                continue;
            }

            $run['done']++;
        }

        return $rows->count() === self::BATCH;
    }

    protected static function copyTo(CustomEmoji $row, string $target): bool
    {
        $path = (string) $row->media_path;

        try {
            $disk = CustomEmojiStorageService::disk($target);

            if (! $disk->exists('public/'.$path)) {
                $bytes = CustomEmojiStorageService::read($row->disk, $path);

                if (! $bytes || ! $disk->put('public/'.$path, $bytes, 'public')) {
                    return false;
                }
            }
        } catch (Throwable $e) {
            report($e);

            return false;
        }

        $oldDisk = $row->disk;
        $row->forceFill(['disk' => $target])->saveQuietly();
        CustomEmojiStorageService::deleteLater($oldDisk, $path);
        CustomEmoji::forget((string) $row->shortcode, $row->uri ? $row->domain : null);

        return true;
    }

    /**
     * @param  array<string, mixed>  $run
     */
    protected static function mergeStep(array &$run): bool
    {
        $query = CustomEmoji::query()->whereNotNull('hash')->whereNotNull('media_path');

        if ($run['cursor']) {
            $query->where('hash', '>', (string) $run['cursor']);
        }

        $hashes = $query
            ->groupBy('hash')
            ->havingRaw('count(*) > 1')
            ->orderBy('hash')
            ->limit(50)
            ->pluck('hash');

        $target = CustomEmojiStorageService::targetDisk();

        foreach ($hashes as $hash) {
            $run['cursor'] = $hash;
            /** @var EloquentCollection<int, CustomEmoji> $rows */
            $rows = CustomEmoji::query()->where('hash', $hash)->whereNotNull('media_path')->orderBy('id')->get();
            $places = $rows->groupBy(fn (CustomEmoji $row) => CustomEmojiStorageService::diskName($row->disk).'|'.$row->media_path);

            if ($places->count() < 2) {
                continue;
            }

            $keep = $places->keys()
                ->sortBy(fn (string $key) => str_starts_with($key, $target.'|') ? 0 : 1)
                ->first(function (string $key) {
                    [$disk, $path] = explode('|', $key, 2);

                    return CustomEmojiStorageService::exists($disk, $path);
                });

            if (! $keep) {
                self::failed($run, $rows->first());

                continue;
            }

            [$keepDisk, $keepPath] = explode('|', $keep, 2);
            $source = $places->get($keep)->first();

            foreach ($places as $key => $group) {
                if ($key === $keep) {
                    continue;
                }

                foreach ($group as $row) {
                    $oldDisk = $row->disk;
                    $oldPath = $row->media_path;
                    $row->forceFill([
                        'disk' => $keepDisk,
                        'media_path' => $keepPath,
                        'size' => $row->size ?? $source?->size,
                        'width' => $row->width ?? $source?->width,
                        'height' => $row->height ?? $source?->height,
                    ])->saveQuietly();
                    CustomEmojiStorageService::deleteLater($oldDisk, $oldPath);
                    CustomEmoji::forget((string) $row->shortcode, $row->uri ? $row->domain : null);
                }
            }

            $run['done']++;
        }

        return $hashes->count() === 50;
    }

    /**
     * @param  array<string, mixed>  $run
     */
    protected static function clearStep(array &$run): bool
    {
        $domains = $run['action'] === 'remove' ? (array) ($run['params']['domains'] ?? []) : null;
        $query = CustomEmoji::query()->whereNotNull('uri');

        if ($domains !== null) {
            $query->whereIn('domain', $domains);
        }

        /** @var EloquentCollection<int, CustomEmoji> $rows */
        $rows = $query->orderBy('id')->limit(self::BATCH)->get();

        foreach ($rows as $row) {
            $disk = $row->disk;
            $path = $row->media_path;
            CustomEmoji::forget((string) $row->shortcode, $row->domain);
            $row->delete();
            CustomEmojiStorageService::deleteLater($disk, $path);
            $run['done']++;
        }

        return $rows->count() === self::BATCH;
    }

    /**
     * @param  array<string, mixed>  $params
     * @return Builder<CustomEmoji>
     */
    protected static function webpQuery(array $params): Builder
    {
        $query = CustomEmoji::query()->whereNotNull('media_path')->where('media_path', 'not like', '%.webp');

        if (($params['scope'] ?? 'remote') !== 'all') {
            $query->whereNotNull('uri');
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>  $run
     */
    protected static function webpStep(array &$run): bool
    {
        $query = self::webpQuery((array) $run['params']);

        if ($run['cursor']) {
            $query->where('id', '>', (int) $run['cursor']);
        }

        /** @var EloquentCollection<int, CustomEmoji> $rows */
        $rows = $query->orderBy('id')->limit(self::BATCH)->get();

        foreach ($rows as $row) {
            $run['cursor'] = $row->id;
            $bytes = CustomEmojiStorageService::read($row->disk, $row->media_path);
            $file = $bytes ? CustomEmojiStorageService::prepare($bytes, false, null, true) : null;

            if (! is_array($file)) {
                self::failed($run, $row);

                continue;
            }

            if ($file['mime'] === 'image/webp') {
                $file['original_size'] = $row->original_size ?? $file['original_size'];

                if (! CustomEmojiStorageService::store($row, $file, CustomEmojiStorageService::diskName($row->disk))) {
                    self::failed($run, $row);

                    continue;
                }
            } else {
                $run['kept'] = (int) ($run['kept'] ?? 0) + 1;
            }

            $run['done']++;
        }

        return $rows->count() === self::BATCH;
    }

    /**
     * @param  array<string, mixed>  $run
     */
    protected static function failed(array &$run, ?CustomEmoji $row): void
    {
        $run['failed']++;

        if ($row && count($run['failed_names']) < 5) {
            $run['failed_names'][] = trim((string) $row->shortcode, ':');
        }
    }
}
