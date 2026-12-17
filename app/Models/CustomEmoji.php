<?php

namespace App\Models;

use App\Services\CustomEmojiStorageService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $shortcode
 * @property string|null $media_path
 * @property string|null $domain
 * @property bool $disabled
 * @property string|null $uri
 * @property string|null $image_remote_url
 * @property int|null $category_id
 * @property string|null $disk
 * @property string|null $hash
 * @property int|null $size
 * @property int|null $width
 * @property int|null $height
 * @property int|null $original_size
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read CustomEmojiCategory|null $category
 *
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomEmoji duplicateShortcodes()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomEmoji newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomEmoji newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomEmoji query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomEmoji whereCategoryId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomEmoji whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomEmoji whereDisabled($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomEmoji whereDomain($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomEmoji whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomEmoji whereImageRemoteUrl($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomEmoji whereMediaPath($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomEmoji whereShortcode($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomEmoji whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomEmoji whereUri($value)
 *
 * @mixin \Eloquent
 */
class CustomEmoji extends Model
{
    use HasFactory;

    const SCAN_RE = "/(?<=[^[:alnum:]:]|\n|^):([a-zA-Z0-9_]{2,}):(?=[^[:alnum:]:]|$)/x";

    const CACHE_KEY = 'pf:custom_emoji:';

    const SCAN_KEY = 'pf:custom_emoji:v2:';

    protected $guarded = [];

    public function category(): BelongsTo
    {
        return $this->belongsTo(CustomEmojiCategory::class, 'category_id');
    }

    /**
     * Restrict the query to shortcodes that appear on more than one row.
     */
    public function scopeDuplicateShortcodes($query)
    {
        // Select only the grouped column so the aggregate is valid on
        // Postgres (a bare `select *` with GROUP BY is rejected because
        // non-grouped columns must appear in GROUP BY or an aggregate).
        return $query->select('shortcode')->groupBy('shortcode')->havingRaw('count(*) > 1');
    }

    public static function scanKey(string $shortcode, ?string $domain = null): string
    {
        return self::SCAN_KEY.($domain ? strtolower($domain) : '_').':'.trim($shortcode, ':');
    }

    public static function forget(string $shortcode, ?string $domain = null): void
    {
        $name = trim($shortcode, ':');
        Cache::forget(self::CACHE_KEY.$name);
        Cache::forget(self::scanKey($name, $domain));
    }

    public static function domainFor(int|string|null $profileId): ?string
    {
        if (! $profileId) {
            return null;
        }

        return Cache::remember(self::SCAN_KEY.'pd:'.$profileId, 86400, fn () => Profile::query()->whereKey($profileId)->value('domain') ?? '') ?: null;
    }

    public static function forStatus(Status $status): array
    {
        $text = self::statusText($status);

        if ($text === '') {
            return [];
        }

        return self::scan($text, false, $status->local ? null : self::domainFor($status->profile_id));
    }

    public static function statusText(Status $status): string
    {
        return trim((string) $status->caption."\n".(string) $status->cw_summary);
    }

    public static function forProfile(Profile $profile): array
    {
        $text = trim($profile->name."\n".strip_tags((string) $profile->bio));

        return $text === '' ? [] : self::scan($text, false, $profile->domain);
    }

    /**
     * @param  array<int, mixed>  $emojis
     */
    public static function strip(?string $text, array $emojis): string
    {
        $text = (string) $text;
        $codes = collect($emojis)
            ->map(fn ($emoji) => is_array($emoji) ? ($emoji['shortcode'] ?? null) : null)
            ->filter(fn ($code) => is_string($code) && $code !== '')
            ->flip();

        if ($codes->isEmpty() || ! str_contains($text, ':')) {
            return $text;
        }

        $out = preg_replace_callback(
            '/(^|[^\p{L}\p{N}:]):([a-zA-Z0-9_]{2,}):(?=[^\p{L}\p{N}:]|$)/u',
            fn (array $match) => $codes->has($match[2]) ? $match[1] : $match[0],
            $text
        ) ?? $text;

        return trim((string) preg_replace('/[ \t]{2,}/u', ' ', $out));
    }

    public static function scan($text, $activitypub = false, ?string $domain = null)
    {
        if ((bool) config_cache('federation.custom_emoji.enabled') === false || ! is_string($text) || $text === '') {
            return [];
        }

        $domain = $domain ? strtolower($domain) : null;

        if ($domain !== null && $domain === strtolower((string) config('pixelfed.domain.app'))) {
            $domain = null;
        }

        return Str::matchAll(self::SCAN_RE, $text)
            ->unique()
            ->take(50)
            ->map(function ($match) use ($activitypub, $domain) {
                $tag = Cache::remember(self::scanKey($match, $domain), 14400, function () use ($match, $domain) {
                    $emoji = self::query()
                        ->whereDisabled(false)
                        ->whereIn('shortcode', [':'.$match.':', $match])
                        ->when($domain === null, fn ($q) => $q->whereNull('uri'), fn ($q) => $q->whereNotNull('uri')->where('domain', $domain))
                        ->whereNotNull('media_path')
                        ->orderBy('id')
                        ->first();

                    if (! $emoji) {
                        return false;
                    }

                    return [
                        'id' => $emoji->id,
                        'shortcode' => trim($emoji->shortcode, ':'),
                        'media_path' => $emoji->media_path,
                        'disk' => $emoji->disk,
                        'updated_at' => $emoji->updated_at?->toAtomString(),
                    ];
                });

                if (! is_array($tag)) {
                    return null;
                }

                $url = CustomEmojiStorageService::url($tag['disk'] ?? null, $tag['media_path']);

                if (! $url) {
                    return null;
                }

                if ($activitypub == true) {
                    $ext = strtolower(pathinfo((string) $tag['media_path'], PATHINFO_EXTENSION));

                    return [
                        'id' => url('emojis/'.$tag['id']),
                        'type' => 'Emoji',
                        'name' => ':'.$tag['shortcode'].':',
                        'updated' => $tag['updated_at'],
                        'icon' => [
                            'type' => 'Image',
                            'mediaType' => match ($ext) {
                                'png' => 'image/png',
                                'gif' => 'image/gif',
                                'webp' => 'image/webp',
                                default => 'image/jpeg',
                            },
                            'url' => $url,
                        ],
                    ];
                }

                return [
                    'shortcode' => $match,
                    'url' => $url,
                    'static_url' => $url,
                    'visible_in_picker' => true,
                ];
            })
            ->filter()
            ->values()
            ->toArray();
    }
}
