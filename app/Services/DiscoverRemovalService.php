<?php

namespace App\Services;

use App\Models\DiscoverRemoval;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

class DiscoverRemovalService
{
    public const string CACHE_KEY = 'pf:discover:removals:v1';

    public const int CACHE_TTL = 86400;

    /**
     * @return array{posts: array<int, true>, accounts: array<int, true>}
     */
    public static function sets(): array
    {
        return Cache::remember(self::CACHE_KEY, self::CACHE_TTL, function () {
            $posts = [];
            $accounts = [];

            foreach (DiscoverRemoval::query()->get(['kind', 'target_id']) as $removal) {
                if ($removal->kind === DiscoverRemoval::KIND_POST) {
                    $posts[(int) $removal->target_id] = true;
                } else {
                    $accounts[(int) $removal->target_id] = true;
                }
            }

            return ['posts' => $posts, 'accounts' => $accounts];
        });
    }

    public static function remove(string $kind, int $targetId, ?int $authorId, ?int $removedBy, ?string $note): DiscoverRemoval
    {
        $removal = DiscoverRemoval::query()->firstOrNew(['kind' => $kind, 'target_id' => $targetId]);

        if (! $removal->exists) {
            $removal->author_id = $authorId;
            $removal->removed_by = $removedBy;
            $removal->note = $note !== null && trim($note) !== '' ? trim($note) : null;
            $removal->created_at = Carbon::now();
            $removal->save();
            self::forget();
        }

        return $removal;
    }

    public static function restore(DiscoverRemoval $removal): void
    {
        $removal->delete();
        self::forget();
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
