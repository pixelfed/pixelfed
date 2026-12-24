<?php

namespace App\Services\Federation;

use App\Jobs\StatusPipeline\ReplyBackfillPipeline;
use App\Models\RemoteVideo;
use App\Models\Status;
use App\Services\GatedConversationService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

class ReplyBackfillService
{
    public const CHECKING = 'checking';

    public const DONE = 'done';

    public const QUEUE = 'low';

    private const STATE_KEY = 'pf:backfill:replies:v1:';

    private const QUOTA_KEY = 'pf:backfill:replies:person:';

    private const CHECKING_TTL = 600;

    private const DONE_TTL = 86400;

    private const HOPS = 32;

    public static function enabled(): bool
    {
        return (bool) config_cache('federation.activitypub.enabled')
            && (bool) config_cache('federation.activitypub.backfill.enabled');
    }

    public static function root(Status $status): Status
    {
        $current = $status;

        for ($hop = 0; $hop < self::HOPS && $current->in_reply_to_id; $hop++) {
            $parent = Status::query()->find($current->in_reply_to_id);

            if (! $parent) {
                break;
            }

            $current = $parent;
        }

        return $current;
    }

    public static function objectId(Status $status): ?string
    {
        $id = $status->object_url ?: $status->uri;

        return is_string($id) && str_starts_with($id, 'https://') ? $id : null;
    }

    public static function host(Status $status): ?string
    {
        $id = self::objectId($status);
        $host = $id ? parse_url($id, PHP_URL_HOST) : null;

        return is_string($host) && $host !== '' ? strtolower($host) : null;
    }

    public static function eligible(Status $root): bool
    {
        $host = self::host($root);

        return ! $root->local
            && $host !== null
            && $root->reblog_of_id === null
            && in_array($root->scope, ThreadCollectionService::SCOPES, true)
            && ! GatedConversationService::isProtected($root->id)
            && FederationPolicy::allows($host)
            && $root->created_at !== null
            && $root->created_at->lte(now()->subSeconds(max(0, (int) config('federation.activitypub.backfill.initial_wait'))));
    }

    /**
     * @return array{state: string, host: string, checked_at: string|null, found: int}|null
     */
    public static function queue(Status $status, ?int $profileId = null): ?array
    {
        if (! self::enabled()) {
            return null;
        }

        $root = self::root($status);

        if (! self::eligible($root)) {
            return null;
        }

        $state = self::state($root);

        if ($state !== null && ! self::due($state, $root)) {
            return self::present($root, $state);
        }

        if ($profileId !== null && ! self::allowed($profileId)) {
            return null;
        }

        $state = ['state' => self::CHECKING, 'checked_at' => $state['checked_at'] ?? null, 'found' => 0];
        Cache::put(self::STATE_KEY.$root->id, $state, self::CHECKING_TTL);

        ReplyBackfillPipeline::dispatch((int) $root->id)->onQueue(self::QUEUE);

        return self::present($root, $state);
    }

    /**
     * @return array{state: string, host: string, checked_at: string|null, found: int}|null
     */
    public static function meta(Status $status): ?array
    {
        if (! self::enabled()) {
            return null;
        }

        $root = self::root($status);
        $state = self::eligible($root) ? self::state($root) : null;

        return $state === null ? null : self::present($root, $state);
    }

    public static function allowed(int $profileId): bool
    {
        return FetchQuota::take(
            self::QUOTA_KEY.$profileId,
            (int) config('federation.activitypub.backfill.user_hourly'),
            (int) config('federation.activitypub.backfill.user_daily'),
        ) === null;
    }

    public static function finish(int $rootId, int $found): void
    {
        Cache::put(self::STATE_KEY.$rootId, [
            'state' => self::DONE,
            'checked_at' => now()->toIso8601String(),
            'found' => $found,
        ], self::DONE_TTL);
    }

    /**
     * @return array{state: string, checked_at: string|null, found: int}|null
     */
    private static function state(Status $root): ?array
    {
        $state = Cache::get(self::STATE_KEY.$root->id);

        if (! is_array($state) || ! in_array($state['state'] ?? null, [self::CHECKING, self::DONE], true)) {
            return null;
        }

        return [
            'state' => $state['state'],
            'checked_at' => is_string($state['checked_at'] ?? null) ? $state['checked_at'] : null,
            'found' => (int) ($state['found'] ?? 0),
        ];
    }

    /**
     * @param  array{state: string, checked_at: string|null, found: int}  $state
     */
    private static function due(array $state, Status $root): bool
    {
        if ($state['state'] === self::CHECKING) {
            return false;
        }

        $cooldown = max(60, (int) config($root->type === RemoteVideo::STATUS_TYPE
            ? 'federation.activitypub.backfill.video_cooldown'
            : 'federation.activitypub.backfill.cooldown'));

        return $state['checked_at'] === null || Carbon::parse($state['checked_at'])->lte(now()->subSeconds($cooldown));
    }

    /**
     * @param  array{state: string, checked_at: string|null, found: int}  $state
     * @return array{state: string, host: string, checked_at: string|null, found: int}
     */
    private static function present(Status $root, array $state): array
    {
        return [
            'state' => $state['state'],
            'host' => (string) self::host($root),
            'checked_at' => $state['checked_at'],
            'found' => $state['found'],
        ];
    }
}
