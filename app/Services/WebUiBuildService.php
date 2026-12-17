<?php

namespace App\Services;

use FilesystemIterator;
use Illuminate\Support\Facades\Cache;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class WebUiBuildService
{
    public const CURRENT_KEY = 'pf:webui:build:';

    public static function current(?string $manifest = null): ?string
    {
        if ($manifest === null && is_file(public_path('hot'))) {
            return null;
        }

        $manifest ??= public_path('build/manifest.json');
        $modified = @filemtime($manifest);

        if ($modified === false) {
            return null;
        }

        $build = Cache::remember(self::CURRENT_KEY.md5($manifest).':'.$modified, 86400, function () use ($manifest) {
            $hash = @hash_file('sha256', $manifest);

            return $hash === false ? '' : substr($hash, 0, 16);
        });

        return $build === '' ? null : $build;
    }

    public static function builtAt(): ?int
    {
        $manifest = public_path('build/manifest.json');

        return is_file($manifest) ? (int) filemtime($manifest) : null;
    }

    public static function isStale(): bool
    {
        $built = self::builtAt();

        return $built === null || self::newestSource() > $built;
    }

    public static function newestSource(): int
    {
        $newest = 0;

        foreach (['package-lock.json', 'vite.config.ts'] as $file) {
            if (is_file(base_path($file))) {
                $newest = max($newest, (int) filemtime(base_path($file)));
            }
        }

        foreach ([resource_path('js'), resource_path('css')] as $dir) {
            if (! is_dir($dir)) {
                continue;
            }

            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));

            foreach ($files as $file) {
                $newest = max($newest, (int) $file->getMTime());
            }
        }

        return $newest;
    }
}
