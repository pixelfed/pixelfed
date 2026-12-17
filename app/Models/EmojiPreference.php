<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $profile_id
 * @property int $skin_tone
 * @property array<int, array{e: string, s: float, t: int}>|null $frequent
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * @method static \Illuminate\Database\Eloquent\Builder<static>|EmojiPreference newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|EmojiPreference newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|EmojiPreference query()
 *
 * @mixin \Eloquent
 */
class EmojiPreference extends Model
{
    public const int HALF_LIFE_DAYS = 14;

    public const int LIMIT = 64;

    public const string TONES = '/[\x{1F3FB}-\x{1F3FF}]/u';

    public const string CUSTOM = '/^:[A-Za-z0-9_]{2,64}:$/';

    public const string SYSTEM = '/^[\p{Extended_Pictographic}\p{Emoji_Component}\x{200D}\x{FE0F}\x{20E3}]{1,16}$/u';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'skin_tone' => 'integer',
            'frequent' => 'array',
        ];
    }

    public static function forProfile(int $profileId): self
    {
        return self::query()->firstOrNew(['profile_id' => $profileId], ['skin_tone' => 0, 'frequent' => []]);
    }

    public static function key(string $emoji): ?string
    {
        $emoji = trim($emoji);

        if (preg_match(self::CUSTOM, $emoji)) {
            return $emoji;
        }

        $base = (string) preg_replace(self::TONES, '', $emoji);

        return $base !== '' && preg_match(self::SYSTEM, $base) ? $base : null;
    }

    /**
     * @param  array<string, int>  $uses
     */
    public function record(array $uses, ?int $now = null): void
    {
        $now ??= now()->timestamp;
        $entries = [];

        foreach ($this->frequent ?? [] as $entry) {
            $entries[$entry['e']] = $entry;
        }

        foreach ($uses as $emoji => $count) {
            $current = isset($entries[$emoji]) ? self::decayed($entries[$emoji], $now) : 0.0;
            $entries[$emoji] = ['e' => $emoji, 's' => $current + max(1, $count), 't' => $now];
        }

        $this->frequent = collect($entries)
            ->map(fn (array $entry) => ['e' => $entry['e'], 's' => round(self::decayed($entry, $now), 4), 't' => $now])
            ->filter(fn (array $entry) => $entry['s'] >= 0.01)
            ->sortByDesc('s')
            ->take(self::LIMIT)
            ->values()
            ->all();
    }

    /**
     * @return array{skin_tone: int, half_life_days: int, frequent: array<int, array{emoji: string, score: float}>}
     */
    public function toApi(?int $now = null): array
    {
        $now ??= now()->timestamp;

        return [
            'skin_tone' => (int) $this->skin_tone,
            'half_life_days' => self::HALF_LIFE_DAYS,
            'frequent' => collect($this->frequent ?? [])
                ->map(fn (array $entry) => ['emoji' => $entry['e'], 'score' => round(self::decayed($entry, $now), 4)])
                ->sortByDesc('score')
                ->values()
                ->all(),
        ];
    }

    /**
     * @param  array{e: string, s: float, t: int}  $entry
     */
    protected static function decayed(array $entry, int $now): float
    {
        $age = max(0, $now - (int) $entry['t']);

        return (float) $entry['s'] * 2 ** (-$age / (self::HALF_LIFE_DAYS * 86400));
    }
}
