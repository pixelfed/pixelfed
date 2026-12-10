<?php

namespace App\Services\Translation;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class TranslationModelService
{
    public const CATALOG_KEY = 'pf:translation:catalog:v1';

    public const SOURCES = ['server', 'mozilla'];

    public const WASM_MAJOR = 4;

    public const MODEL_MAJOR = 3;

    protected const FIELDS = ['id', 'name', 'version', 'fileType', 'sourceLanguage', 'targetLanguage', 'variant', 'filter_expression', 'decompressedHash', 'decompressedSize'];

    public static function enabled(): bool
    {
        return (bool) config_cache('translation.enabled');
    }

    public static function source(): string
    {
        $source = config_cache('translation.source');

        return in_array($source, self::SOURCES, true) ? $source : 'server';
    }

    public static function serves(): bool
    {
        return self::enabled() && self::source() === 'server';
    }

    public static function validHash(mixed $hash): bool
    {
        return is_string($hash) && preg_match('/^[a-f0-9]{64}$/', $hash) === 1;
    }

    /**
     * @return array{wasm: list<array<string, mixed>>, models: list<array<string, mixed>>}
     */
    public static function catalog(): array
    {
        /** @var array{wasm: list<array<string, mixed>>, models: list<array<string, mixed>>} */
        return Cache::remember(self::CATALOG_KEY, (int) config('translation.catalog_ttl', 21600), fn () => [
            'wasm' => self::records('translations-wasm-v2', self::WASM_MAJOR, fn (array $record) => ($record['name'] ?? null) === 'bergamot-translator'),
            'models' => self::records('translations-models-v2', self::MODEL_MAJOR, fn (array $record) => is_string($record['sourceLanguage'] ?? null) && is_string($record['targetLanguage'] ?? null)),
        ]);
    }

    /**
     * @param  callable(array<string, mixed>): bool  $keep
     * @return list<array<string, mixed>>
     */
    protected static function records(string $collection, int $major, callable $keep): array
    {
        $response = Http::timeout(20)->acceptJson()->get(rtrim((string) config('translation.records_url'), '/')."/{$collection}/records");
        $data = $response->successful() ? $response->json('data') : null;

        if (! is_array($data) || $data === []) {
            throw new RuntimeException("Mozilla's {$collection} list is unavailable.");
        }

        $out = [];

        foreach ($data as $record) {
            if (! is_array($record) || ! $keep($record) || (int) ($record['version'] ?? 0) !== $major) {
                continue;
            }

            $attachment = is_array($record['attachment'] ?? null) ? $record['attachment'] : [];
            $hash = strtolower((string) ($attachment['hash'] ?? ''));
            $location = $attachment['location'] ?? null;

            if (! self::validHash($hash) || ! is_string($location) || str_contains($location, '..')) {
                continue;
            }

            $row = array_intersect_key($record, array_flip(self::FIELDS));
            $row['attachment'] = [
                'hash' => $hash,
                'size' => (int) ($attachment['size'] ?? 0),
                'filename' => (string) ($attachment['filename'] ?? ''),
                'location' => ltrim($location, '/'),
            ];
            $out[] = $row;
        }

        return $out;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function record(string $hash): ?array
    {
        $catalog = self::catalog();

        foreach ([...$catalog['wasm'], ...$catalog['models']] as $record) {
            if ($record['attachment']['hash'] === $hash) {
                return $record;
            }
        }

        return null;
    }

    public static function directory(): string
    {
        return rtrim((string) config('translation.path'), '/');
    }

    public static function path(string $hash): string
    {
        return self::directory().'/'.$hash;
    }

    /**
     * @param  array<string, mixed>  $record
     *
     * @throws RuntimeException|LockTimeoutException
     */
    public static function fetch(array $record): string
    {
        $hash = $record['attachment']['hash'];
        $path = self::path($hash);

        if (is_file($path)) {
            @touch($path);

            return $path;
        }

        $lock = Cache::lock('pf:translation:fetch:'.$hash, 300);
        $lock->block(90);

        try {
            if (is_file($path)) {
                return $path;
            }

            if (! is_dir(self::directory())) {
                @mkdir(self::directory(), 0755, true);
            }

            @set_time_limit(300);
            $part = $path.'.part-'.Str::random(8);
            $url = rtrim((string) config('translation.files_url'), '/').'/'.$record['attachment']['location'];
            $response = Http::timeout(240)->withOptions(['sink' => $part])->get($url);

            if (! $response->successful() || ! is_file($part) || hash_file('sha256', $part) !== $hash) {
                @unlink($part);

                throw new RuntimeException('The file did not download from Mozilla.');
            }

            rename($part, $path);

            return $path;
        } finally {
            $lock->release();
        }
    }

    /**
     * @return array{bytes: int, files: int, pairs: int, last_used_at: ?string}
     */
    public static function usage(): array
    {
        $files = self::stored();
        $pairs = [];

        if ($files !== []) {
            try {
                foreach (self::catalog()['models'] as $record) {
                    if (isset($files[$record['attachment']['hash']])) {
                        $pairs[$record['sourceLanguage'].'>'.$record['targetLanguage']] = true;
                    }
                }
            } catch (RuntimeException) {
                $pairs = [];
            }
        }

        $used = $files === [] ? null : max(array_column($files, 'mtime'));

        return [
            'bytes' => array_sum(array_column($files, 'size')),
            'files' => count($files),
            'pairs' => count($pairs),
            'last_used_at' => $used ? date(DATE_ATOM, $used) : null,
        ];
    }

    public static function clear(): int
    {
        $count = 0;

        foreach (glob(self::directory().'/*') ?: [] as $file) {
            if (is_file($file) && @unlink($file)) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * @return array<string, array{size: int, mtime: int}>
     */
    protected static function stored(): array
    {
        $out = [];

        foreach (glob(self::directory().'/*') ?: [] as $file) {
            $name = basename($file);

            if (is_file($file) && self::validHash($name)) {
                $out[$name] = ['size' => (int) filesize($file), 'mtime' => (int) filemtime($file)];
            }
        }

        return $out;
    }
}
