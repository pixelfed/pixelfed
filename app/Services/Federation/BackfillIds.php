<?php

namespace App\Services\Federation;

use App\Models\Status;
use App\Services\SnowflakeService;
use Illuminate\Support\Carbon;

class BackfillIds
{
    public const RECENT_SECONDS = 300;

    private static int $depth = 0;

    public static function during(callable $callback): mixed
    {
        self::$depth++;

        try {
            return $callback();
        } finally {
            self::$depth--;
        }
    }

    public static function active(): bool
    {
        return self::$depth > 0;
    }

    public static function assign(Status $status): void
    {
        if (! self::active() || $status->local || $status->uri === null || $status->created_at === null) {
            return;
        }

        $created = Carbon::instance($status->created_at);

        if ($created->gte(now()->subSeconds(self::RECENT_SECONDS))) {
            return;
        }

        $status->setAttribute($status->getKeyName(), SnowflakeService::at($created));
    }
}
