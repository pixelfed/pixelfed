<?php

namespace App\Services\Status;

use App\Models\Profile;
use App\Models\Status;
use App\Models\StatusFetcher;
use App\Util\ActivityPub\Helpers;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class StatusFetcherService
{
    public const CACHE_KEY = 'pf:status-fetchers:v1:';

    public const RECORD_EVERY = 86400;

    public const RETENTION_DAYS = 180;

    public const MAX_INBOXES = 5000;

    public const PRUNE_CHUNK = 1000;

    public static function record(Status $status, ?Profile $signer): bool
    {
        if (! $signer || $signer->domain === null || $status->uri !== null || $status->reblog_of_id !== null) {
            return false;
        }

        $domain = strtolower(trim((string) $signer->domain));
        $inbox = $signer->sharedInbox ?: $signer->inbox_url;

        if ($domain === '' || ! is_string($inbox) || $inbox === '' || strlen($inbox) > 2048) {
            return false;
        }

        if (strcasecmp((string) parse_url($inbox, PHP_URL_HOST), $domain) !== 0 || Helpers::isLocalDomain($domain)) {
            return false;
        }

        if (! Cache::add(self::CACHE_KEY.$status->id.':'.$domain, 1, self::RECORD_EVERY)) {
            return false;
        }

        try {
            $now = now();

            StatusFetcher::query()->upsert(
                [[
                    'status_id' => $status->id,
                    'domain' => $domain,
                    'inbox' => $inbox,
                    'fetched_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]],
                ['status_id', 'domain'],
                ['inbox', 'fetched_at', 'updated_at']
            );
        } catch (Throwable $e) {
            Log::info('StatusFetcherService: fetch not recorded', ['status_id' => $status->id, 'domain' => $domain, 'error' => $e->getMessage()]);

            return false;
        }

        return true;
    }

    public static function inboxes(int|string $statusId): array
    {
        return StatusFetcher::query()
            ->where('status_id', $statusId)
            ->where('fetched_at', '>', now()->subDays(self::RETENTION_DAYS))
            ->orderByDesc('fetched_at')
            ->limit(self::MAX_INBOXES)
            ->pluck('inbox')
            ->filter(fn ($inbox) => is_string($inbox) && $inbox !== '')
            ->values()
            ->all();
    }

    public static function purge(int|string $statusId): void
    {
        StatusFetcher::query()->where('status_id', $statusId)->delete();
    }

    public static function prune(int $days = self::RETENTION_DAYS): int
    {
        $before = now()->subDays(max(1, $days));
        $total = 0;

        do {
            $ids = StatusFetcher::query()
                ->where('fetched_at', '<', $before)
                ->orderBy('id')
                ->limit(self::PRUNE_CHUNK)
                ->pluck('id');

            if ($ids->isEmpty()) {
                break;
            }

            $total += StatusFetcher::query()->whereIn('id', $ids)->delete();
        } while ($ids->count() === self::PRUNE_CHUNK);

        return $total;
    }
}
