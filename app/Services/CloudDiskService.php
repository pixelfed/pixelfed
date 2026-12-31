<?php

namespace App\Services;

use App\Models\ConfigCache;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Throwable;

class CloudDiskService
{
    public const SOURCE_KEY = 'filesystems.cloud_source';

    private const CACHE_KEY = 'pf:cloud-disk:v1:';

    private const FIELDS = ['key', 'secret', 'region', 'bucket', 'visibility', 'endpoint', 'url', 'use_path_style_endpoint'];

    public static function name(): string
    {
        $disk = (string) config('filesystems.cloud', 's3');

        return in_array($disk, ['s3', 'spaces'], true) ? $disk : 's3';
    }

    public static function config(?string $disk = null): array
    {
        $disk ??= self::name();
        $env = self::env($disk);
        $saved = self::saved($disk);

        return self::usesSaved($env, $saved) ? [...$env, ...$saved['fields']] : $env;
    }

    public static function env(?string $disk = null): array
    {
        return (array) config('filesystems.disks.'.($disk ?? self::name()));
    }

    public static function source(): ?string
    {
        $env = self::env();

        return match (true) {
            self::usesSaved($env, self::saved(self::name())) => 'settings',
            filled($env['bucket'] ?? null) => 'env',
            default => null,
        };
    }

    public static function envReady(): bool
    {
        return self::complete(self::env());
    }

    public static function ready(): bool
    {
        return self::hasKeys(self::config());
    }

    public static function holds(string $url): bool
    {
        if (self::source() === 'settings') {
            return parse_url($url, PHP_URL_HOST) === parse_url(Storage::disk(self::name())->url('x'), PHP_URL_HOST);
        }

        return str_contains($url, (string) (config('filesystems.disks.s3.url') ?? config('filesystems.disks.s3.endpoint')));
    }

    public static function forget(): void
    {
        foreach (['s3', 'spaces'] as $disk) {
            Cache::memo()->forget(self::CACHE_KEY.$disk);
            Storage::forgetDisk($disk);
        }
    }

    public static function restartWorkers(): void
    {
        rescue(fn () => Artisan::call('queue:restart'));
    }

    private static function saved(string $disk): array
    {
        $none = ['chosen' => false, 'fields' => []];

        if (! config('instance.enable_cc')) {
            return $none;
        }

        try {
            $prefix = "filesystems.disks.{$disk}.";
            $rows = Cache::memo()->remember(self::CACHE_KEY.$disk, now()->addHours(12), fn () => ConfigCache::query()
                ->whereIn('k', [self::SOURCE_KEY, ...array_map(fn (string $field) => $prefix.$field, self::FIELDS)])
                ->pluck('v', 'k')
                ->all());
            $fields = [];

            foreach (self::FIELDS as $field) {
                if (! array_key_exists($prefix.$field, $rows)) {
                    continue;
                }

                $value = $rows[$prefix.$field];
                $fields[$field] = match (true) {
                    $field === 'use_path_style_endpoint' => (bool) $value,
                    blank($value) => null,
                    in_array($prefix.$field, ConfigCacheService::PROTECTED_KEYS, true) => decrypt($value),
                    default => $value,
                };
            }

            return ['chosen' => ($rows[self::SOURCE_KEY] ?? null) === $disk, 'fields' => $fields];
        } catch (Throwable) {
            return $none;
        }
    }

    private static function usesSaved(array $env, array $saved): bool
    {
        return self::complete($saved['fields']) && ($saved['chosen'] || blank($env['bucket'] ?? null));
    }

    private static function complete(array $config): bool
    {
        return self::hasKeys($config) && filled($config['bucket'] ?? null);
    }

    private static function hasKeys(array $config): bool
    {
        return filled($config['key'] ?? null) && filled($config['secret'] ?? null);
    }
}
