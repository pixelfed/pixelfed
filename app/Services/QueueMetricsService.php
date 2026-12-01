<?php

namespace App\Services;

use Illuminate\Support\Facades\Redis;
use Throwable;

class QueueMetricsService
{
    public const KEY = 'pf:queues:m:';

    private const TTL = 7800;

    public static function record(?string $queue, bool $failed): void
    {
        try {
            $key = self::KEY.now()->format('YmdHi');
            $redis = Redis::connection();
            $value = $redis->hincrby($key, ($failed ? 'f:' : 'd:').self::queueName($queue), 1);

            if ((int) $value === 1) {
                $redis->expire($key, self::TTL);
            }
        } catch (Throwable) {
        }
    }

    public static function queueName(?string $queue): string
    {
        $queue = (string) $queue;

        if (str_starts_with($queue, 'queues:')) {
            $queue = substr($queue, 7);
        }

        return $queue !== '' ? mb_substr($queue, 0, 64) : 'default';
    }

    /**
     * @return array<int, array{at: int, done: int, failed: int, queues: array<string, array{done: int, failed: int}>}>
     */
    public static function minutes(int $count = 60): array
    {
        $now = now()->startOfMinute();
        $out = [];

        try {
            $redis = Redis::connection();
        } catch (Throwable) {
            $redis = null;
        }

        for ($i = $count - 1; $i >= 0; $i--) {
            $at = $now->copy()->subMinutes($i);
            $row = ['at' => $at->timestamp, 'done' => 0, 'failed' => 0, 'queues' => []];

            try {
                $fields = $redis ? $redis->hgetall(self::KEY.$at->format('YmdHi')) : [];
            } catch (Throwable) {
                $fields = [];
            }

            foreach (is_array($fields) ? $fields : [] as $field => $value) {
                $field = (string) $field;
                $kind = str_starts_with($field, 'f:') ? 'failed' : 'done';
                $queue = substr($field, 2);
                $row[$kind] += (int) $value;
                $row['queues'][$queue] ??= ['done' => 0, 'failed' => 0];
                $row['queues'][$queue][$kind] += (int) $value;
            }

            $out[] = $row;
        }

        return $out;
    }
}
