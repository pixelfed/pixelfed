<?php

namespace App\Services;

use App\Models\Status;
use App\Util\Lexer\Extractor;

class RecentHashtagsService
{
    public const SETS = 5;

    public const LOOKBACK = 20;

    public const MAX_TAGS = 30;

    public const TYPES = ['photo', 'photo:album', 'photo:video:album', 'text', 'video', 'video:album'];

    /**
     * @return array<int, array{id: string, created_at: string|null, thumb: string|null, tags: array<int, string>}>
     */
    public static function forProfile(int $profileId): array
    {
        $statuses = Status::whereProfileId($profileId)
            ->whereNull('in_reply_to_id')
            ->whereNull('reblog_of_id')
            ->whereIn('scope', ['public', 'unlisted', 'private'])
            ->whereIn('type', self::TYPES)
            ->orderByDesc('id')
            ->limit(self::LOOKBACK)
            ->get(['id', 'caption', 'created_at']);

        $sets = [];

        foreach ($statuses as $status) {
            $tags = self::tags($status->caption);
            if (! $tags) {
                continue;
            }

            $media = MediaService::get($status->id);

            $sets[] = [
                'id' => (string) $status->id,
                'created_at' => $status->created_at?->toJSON(),
                'thumb' => is_array($media) ? ($media[0]['preview_url'] ?? null) : null,
                'tags' => $tags,
            ];

            if (count($sets) >= self::SETS) {
                break;
            }
        }

        return $sets;
    }

    /**
     * @return array<int, string>
     */
    public static function tags(?string $caption): array
    {
        if ($caption === null || $caption === '') {
            return [];
        }

        $seen = [];
        $out = [];

        foreach (Extractor::create()->extractHashtags($caption) as $tag) {
            $key = mb_strtolower($tag);
            if ($tag === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = '#'.$tag;

            if (count($out) >= self::MAX_TAGS) {
                break;
            }
        }

        return $out;
    }
}
