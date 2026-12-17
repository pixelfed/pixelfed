<?php

namespace App\Services;

use App\Models\Status;
use Illuminate\Support\Facades\Cache;

class LocalOnlyService
{
    public const KEY = 'pf:status:local-only:v1:';

    private const TTL = 1209600;

    public static function is(mixed $statusId): bool
    {
        if (! is_numeric($statusId) || (int) $statusId <= 0) {
            return false;
        }

        return (bool) Cache::remember(self::KEY.$statusId, self::TTL, function () use ($statusId) {
            return (int) Status::query()->whereKey((int) $statusId)->value('local_only') === 1;
        });
    }

    public static function status(mixed $status): bool
    {
        if (! is_array($status) || ! isset($status['id'])) {
            return false;
        }

        if (array_key_exists('local_only', $status)) {
            return (bool) $status['local_only'];
        }

        if (($status['local'] ?? null) === false) {
            return false;
        }

        return self::is($status['id']);
    }

    public static function decorate(array $status): array
    {
        if (! isset($status['id'])) {
            return $status;
        }

        $status['local_only'] = self::status($status);

        if (isset($status['reblog']) && is_array($status['reblog'])) {
            $status['reblog'] = self::decorate($status['reblog']);
        }

        return $status;
    }

    public static function remember(Status $status): void
    {
        Cache::put(self::KEY.$status->id, (bool) $status->local_only, self::TTL);
    }

    public static function forget(mixed $statusId): void
    {
        if (is_numeric($statusId)) {
            Cache::forget(self::KEY.$statusId);
        }
    }

    public static function inherited(mixed ...$statuses): bool
    {
        foreach ($statuses as $status) {
            if ($status instanceof Status && $status->local && $status->local_only) {
                return true;
            }
        }

        return false;
    }
}
