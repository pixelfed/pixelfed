<?php

namespace App\Services\Media;

use App\Models\Media;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class AltTextPolicy
{
    public const MESSAGE = 'Add a description to every photo. You turned this on in your media settings.';

    public static function required(?User $user): bool
    {
        $compose = $user?->settings?->compose_settings;

        return is_array($compose) && ! empty($compose['media_descriptions']);
    }

    public static function photo(?string $mime, ?string $provider = null): bool
    {
        return $provider === null && is_string($mime) && str_starts_with($mime, 'image/');
    }

    public static function described(mixed $text): bool
    {
        return is_string($text) && trim(strip_tags($text)) !== '';
    }

    /**
     * @param  array<int, mixed>  $ids
     */
    public static function missingForMedia(?User $user, array $ids): bool
    {
        if ($ids === [] || ! self::required($user)) {
            return false;
        }

        return Media::query()
            ->whereIn('id', $ids)
            ->whereNull('provider')
            ->where('mime', 'like', 'image/%')
            ->where(fn (Builder $query) => $query->whereNull('caption')->orWhereRaw("TRIM(caption) = ''"))
            ->exists();
    }

    /**
     * @param  array<int, mixed>  $items
     */
    public static function missingForItems(?User $user, array $items): bool
    {
        if ($items === [] || ! self::required($user)) {
            return false;
        }

        $ids = array_map(fn ($item) => is_array($item) ? ($item['id'] ?? null) : null, $items);
        $media = Media::query()->whereIn('id', array_filter($ids))->get(['id', 'mime', 'provider'])->keyBy('id');

        foreach ($items as $item) {
            $row = is_array($item) ? $media->get($item['id'] ?? null) : null;

            if ($row && self::photo($row->mime, $row->provider) && ! self::described($item['alt'] ?? null)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int, mixed>  $alts
     */
    public static function missingAny(?User $user, int $count, array $alts): bool
    {
        if ($count === 0 || ! self::required($user)) {
            return false;
        }

        for ($index = 0; $index < $count; $index++) {
            if (! self::described($alts[$index] ?? null)) {
                return true;
            }
        }

        return false;
    }
}
