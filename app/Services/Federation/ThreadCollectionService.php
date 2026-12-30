<?php

namespace App\Services\Federation;

use App\Models\Status;
use App\Services\PublicContentService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ThreadCollectionService
{
    public const REPLIES_PAGE = 40;

    public const CONTEXT_PAGE = 60;

    public const CONTEXT_LIMIT = 1000;

    public const SCOPES = ['public', 'unlisted'];

    private const SCAN = 200;

    private const HOPS = 32;

    private const CONTEXT_KEY = 'pf:status:ap:context:v1:';

    private const CONTEXT_TTL = 300;

    private const QUOTA_KEY = 'pf:ap:thread-collections:';

    public static function throttle(?string $domain, ?string $ip): ?int
    {
        $who = $domain ? 'domain:'.strtolower($domain) : 'ip:'.($ip ?? 'unknown');

        return FetchQuota::take(
            self::QUOTA_KEY.$who,
            (int) config('federation.activitypub.backfill.server_hourly'),
            (int) config('federation.activitypub.backfill.server_daily'),
        );
    }

    public static function repliesUrl(Status $status): string
    {
        return $status->permalink('/replies');
    }

    public static function contextUrl(Status $root): string
    {
        return $root->permalink('/context');
    }

    /**
     * @return array<string, string>
     */
    public static function noteFields(Status $status): array
    {
        if ($status->uri || ! in_array($status->scope, self::SCOPES, true)) {
            return [];
        }

        $fields = ['replies' => self::repliesUrl($status)];
        $root = self::localRoot($status);

        if ($root !== null) {
            $fields['context'] = self::contextUrl($root);
        }

        return $fields;
    }

    public static function localRoot(Status $status): ?Status
    {
        $current = $status;

        for ($hop = 0; $hop < self::HOPS && $current->in_reply_to_id; $hop++) {
            $parent = Status::query()->find($current->in_reply_to_id);

            if (! $parent) {
                return null;
            }

            $current = $parent;
        }

        if ($current->in_reply_to_id || $current->uri || $current->reblog_of_id || $current->local_only) {
            return null;
        }

        return in_array($current->scope, self::SCOPES, true) ? $current : null;
    }

    /**
     * @return array{items: list<string>, next: int|null}
     */
    public static function repliesPage(Status $status, ?int $minId): array
    {
        $rows = DB::table('statuses')
            ->select(['id', 'uri', 'object_url'])
            ->where('in_reply_to_id', $status->id)
            ->whereNull('deleted_at')
            ->whereIn('scope', self::SCOPES)
            ->where('local_only', false)
            ->when($minId !== null, fn ($query) => $query->where('id', '>', $minId))
            ->orderBy('id')
            ->limit(self::SCAN)
            ->get();

        $items = [];
        $last = null;

        foreach ($rows as $row) {
            if (count($items) >= self::REPLIES_PAGE) {
                return ['items' => $items, 'next' => $last];
            }

            $last = (int) $row->id;
            $id = self::itemId($row);

            if ($id !== null) {
                $items[] = $id;
            }
        }

        return ['items' => $items, 'next' => $rows->count() >= self::SCAN ? $last : null];
    }

    /**
     * @return list<string>
     */
    public static function contextItems(Status $root): array
    {
        $cached = Cache::remember(self::CONTEXT_KEY.$root->id, self::CONTEXT_TTL, fn () => self::thread($root));

        return is_array($cached) ? array_values(array_filter($cached, 'is_string')) : [];
    }

    /**
     * @return list<string>
     */
    private static function thread(Status $root): array
    {
        $rows = [];
        $frontier = [(int) $root->id];

        for ($depth = 0; $frontier !== [] && $depth < self::HOPS && count($rows) < self::CONTEXT_LIMIT; $depth++) {
            $level = DB::table('statuses')
                ->select(['id', 'uri', 'object_url', 'created_at'])
                ->whereIn('in_reply_to_id', $frontier)
                ->whereNull('deleted_at')
                ->whereIn('scope', self::SCOPES)
                ->where('local_only', false)
                ->orderBy('id')
                ->limit(self::CONTEXT_LIMIT - count($rows))
                ->get();

            $frontier = [];

            foreach ($level as $row) {
                $id = self::itemId($row);

                if ($id === null) {
                    continue;
                }

                $rows[] = [(string) $row->created_at, (int) $row->id, $id];
                $frontier[] = (int) $row->id;
            }
        }

        usort($rows, fn (array $a, array $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        return [(string) $root->url(), ...array_column($rows, 2)];
    }

    private static function itemId(object $row): ?string
    {
        $status = PublicContentService::status($row->id, false);

        if ($status === null) {
            return null;
        }

        $id = $row->uri ? ($row->object_url ?: $row->uri) : ($status['url'] ?? null);

        return is_string($id) && $id !== '' ? $id : null;
    }
}
