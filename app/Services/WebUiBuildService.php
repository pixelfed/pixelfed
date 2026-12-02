<?php

namespace App\Services;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class WebUiBuildService
{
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
