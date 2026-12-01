<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Throwable;

class DeliveryMetricsService
{
    public const STEP = 300;

    public const STEPS = 12;

    public const REASONS = ['timeout', 'refused', 'dns', 'tls', 'gone', 'server', 'rejected', 'other'];

    private const KEY = 'pf:services:delivery:metrics:';

    private const TTL = 7200;

    /**
     * @param  array<string, int>  $failed
     */
    public static function record(int $delivered, array $failed = []): void
    {
        $failed = array_filter($failed, fn ($count, $reason) => $count > 0 && in_array($reason, self::REASONS, true), ARRAY_FILTER_USE_BOTH);

        if ($delivered <= 0 && $failed === []) {
            return;
        }

        $key = self::KEY.self::bucket(time());

        try {
            $redis = Redis::connection();
            if ($delivered > 0) {
                $redis->hincrby($key, 'ok', $delivered);
            }
            foreach ($failed as $reason => $count) {
                $redis->hincrby($key, 'f:'.$reason, $count);
            }
            $redis->expire($key, self::TTL);
        } catch (Throwable) {
        }
    }

    /**
     * @return array{steps: array<int, array{at: string, delivered: int, failed: int}>, delivered: int, failed: int, reasons: array<string, int>}
     */
    public static function hour(?int $now = null): array
    {
        $current = self::bucket($now ?? time());
        $buckets = [];

        for ($i = self::STEPS - 1; $i >= 0; $i--) {
            $buckets[] = $current - ($i * self::STEP);
        }

        $rows = [];

        try {
            $redis = Redis::connection();
            foreach ($buckets as $bucket) {
                $rows[] = $redis->hgetall(self::KEY.$bucket);
            }
        } catch (Throwable) {
            $rows = [];
        }

        return self::summarize($buckets, $rows);
    }

    /**
     * @param  array<int, int>  $buckets
     * @param  array<int, mixed>  $rows
     * @return array{steps: array<int, array{at: string, delivered: int, failed: int}>, delivered: int, failed: int, reasons: array<string, int>}
     */
    public static function summarize(array $buckets, array $rows): array
    {
        $reasons = array_fill_keys(self::REASONS, 0);
        $steps = [];
        $delivered = 0;
        $failed = 0;

        foreach ($buckets as $i => $bucket) {
            $row = is_array($rows[$i] ?? null) ? $rows[$i] : [];
            $ok = (int) ($row['ok'] ?? 0);
            $bad = 0;

            foreach (self::REASONS as $reason) {
                $count = (int) ($row['f:'.$reason] ?? 0);
                $reasons[$reason] += $count;
                $bad += $count;
            }

            $delivered += $ok;
            $failed += $bad;
            $steps[] = [
                'at' => Carbon::createFromTimestamp($bucket)->toIso8601String(),
                'delivered' => $ok,
                'failed' => $bad,
            ];
        }

        return [
            'steps' => $steps,
            'delivered' => $delivered,
            'failed' => $failed,
            'reasons' => $reasons,
        ];
    }

    public static function classify(Throwable $error): string
    {
        $message = strtolower($error->getMessage());

        return match (true) {
            str_contains($message, 'timed out') || str_contains($message, 'curl error 28:') => 'timeout',
            str_contains($message, 'connection refused') || str_contains($message, 'curl error 7:') => 'refused',
            str_contains($message, 'could not resolve') || str_contains($message, 'curl error 6:') => 'dns',
            str_contains($message, 'ssl') || str_contains($message, 'tls') || str_contains($message, 'certificate')
                || (bool) preg_match('/curl error (35|51|58|60):/', $message) => 'tls',
            default => 'other',
        };
    }

    public static function statusReason(int $status): string
    {
        return match (true) {
            in_array($status, [404, 410], true) => 'gone',
            $status >= 500 => 'server',
            $status >= 400 => 'rejected',
            default => 'other',
        };
    }

    public static function describe(Throwable|int $error): string
    {
        if (is_int($error)) {
            return trim($error.' '.(HttpResponse::$statusTexts[$error] ?? ''));
        }

        return match (self::classify($error)) {
            'timeout' => 'Timed out',
            'refused' => 'Connection refused',
            'dns' => 'DNS lookup failed',
            'tls' => 'TLS problem',
            default => 'Connection failed',
        };
    }

    /**
     * @return array{queue: string, size: int|null, oldest_at: string|null}
     */
    public static function backlog(): array
    {
        $queue = (string) config('federation.activitypub.delivery.queue', 'deliver');
        $size = null;
        $oldest = null;

        try {
            $size = Queue::size($queue);
        } catch (Throwable) {
        }

        try {
            if (config('queue.default') === 'redis') {
                $raw = Redis::connection(config('queue.connections.redis.connection', 'default'))->lindex('queues:'.$queue, 0);
                $payload = is_string($raw) ? json_decode($raw, true) : null;
                $pushed = is_array($payload) ? ($payload['pushedAt'] ?? $payload['createdAt'] ?? null) : null;
                if (is_numeric($pushed)) {
                    $oldest = Carbon::createFromTimestamp((int) floor((float) $pushed))->toIso8601String();
                }
            }
        } catch (Throwable) {
        }

        return ['queue' => $queue, 'size' => $size, 'oldest_at' => $oldest];
    }

    private static function bucket(int $time): int
    {
        return $time - ($time % self::STEP);
    }
}
