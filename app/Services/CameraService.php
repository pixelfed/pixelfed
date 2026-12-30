<?php

namespace App\Services;

use App\Models\Media;
use App\Models\User;
use App\Services\Media\CameraDetails;
use App\Services\Media\ExifData;
use Illuminate\Support\Facades\Cache;

class CameraService
{
    public const string CACHE_KEY = 'pf:services:camera:v1:';

    public const string PREFS_KEY = 'pf:services:camera:prefs:v1:';

    public const array STYLES = ['inline', 'badge', 'menu', 'overlay'];

    public const string DEFAULT_STYLE = 'inline';

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function forStatus(int|string $statusId): array
    {
        $value = Cache::remember(self::CACHE_KEY.$statusId, 21600, function () use ($statusId) {
            $out = [];

            $rows = Media::query()
                ->where('status_id', $statusId)
                ->whereNotNull('metadata')
                ->get(['id', 'metadata']);

            foreach ($rows as $media) {
                $state = CameraDetails::read($media->metadata);

                if (! $state['hidden'] && $state['camera'] !== null) {
                    $out[(string) $media->id] = $state['camera'];
                }
            }

            return $out;
        });

        return is_array($value) ? $value : [];
    }

    /**
     * @return array<string, list<array{'@type': string, name: string, value: string}>>
     */
    public static function exifData(int|string $statusId, int|string $profileId): array
    {
        [$show, $date] = self::shares($profileId);

        if (! $show) {
            return [];
        }

        $out = [];

        foreach (self::forStatus($statusId) as $mediaId => $camera) {
            $items = ExifData::toActivityPub($camera, $date);

            if ($items !== []) {
                $out[(string) $mediaId] = $items;
            }
        }

        return $out;
    }

    public static function forget(int|string|null $statusId): void
    {
        if ($statusId) {
            Cache::forget(self::CACHE_KEY.$statusId);
        }
    }

    /**
     * @return array{show: bool|null, date: bool, view: bool, style: string}|null
     */
    public static function preferences(int|string $profileId): ?array
    {
        $value = Cache::remember(self::PREFS_KEY.$profileId, 604800, function () use ($profileId) {
            $user = User::query()
                ->where('profile_id', $profileId)
                ->whereNull('status')
                ->with('settings')
                ->first();

            if (! $user) {
                return false;
            }

            $other = $user->settings?->other;

            return is_array($other) ? $other : [];
        });

        return is_array($value) ? self::fromOther($value) : null;
    }

    /**
     * @return array{show: bool|null, date: bool, view: bool, style: string}
     */
    public static function fromOther(mixed $other): array
    {
        $other = is_array($other) ? $other : [];
        $show = $other['camera_details'] ?? null;
        $style = $other['camera_style'] ?? null;

        return [
            'show' => is_bool($show) ? $show : null,
            'date' => (bool) ($other['camera_date'] ?? false),
            'view' => (bool) ($other['camera_view'] ?? true),
            'style' => is_string($style) && in_array($style, self::STYLES, true) ? $style : self::DEFAULT_STYLE,
        ];
    }

    public static function forgetPreferences(int|string|null $profileId): void
    {
        if ($profileId) {
            Cache::forget(self::PREFS_KEY.$profileId);
        }
    }

    /**
     * @return array{0: bool, 1: bool}
     */
    public static function shares(int|string $profileId): array
    {
        $mode = CameraDetails::mode();

        if ($mode === CameraDetails::MODE_OFF) {
            return [false, false];
        }

        $prefs = self::preferences($profileId);

        if ($prefs === null) {
            return [false, false];
        }

        $show = $prefs['show'] ?? ($mode === CameraDetails::MODE_SHOWN);

        return [$show, $show && $prefs['date']];
    }

    public static function sharesByDefault(): bool
    {
        return CameraDetails::mode() === CameraDetails::MODE_SHOWN;
    }

    /**
     * @param  array<string, mixed>  $status
     * @return array<string, mixed>
     */
    public static function apply(array $status, bool $merge = true): array
    {
        $status = self::level($status, $merge);

        if (isset($status['reblog']) && is_array($status['reblog'])) {
            $status['reblog'] = self::level($status['reblog'], $merge);
        }

        return $status;
    }

    /**
     * @param  array<string, mixed>  $status
     * @return array<string, mixed>
     */
    private static function level(array $status, bool $merge): array
    {
        $media = $status['media_attachments'] ?? null;

        if (! is_array($media) || $media === []) {
            return $status;
        }

        foreach ($media as $i => $item) {
            if (is_array($item)) {
                unset($media[$i]['camera']);
            }
        }

        $local = ($status['local'] ?? null) === true;
        $remote = ($status['local'] ?? null) === false;

        if ($merge && isset($status['id']) && ($remote || ($local && isset($status['account']['id'])))) {
            [$show, $date] = $local ? self::shares($status['account']['id']) : [CameraDetails::enabled(), true];
            $map = $show ? self::forStatus($status['id']) : [];

            foreach ($media as $i => $item) {
                $camera = is_array($item) && isset($item['id']) ? ($map[(string) $item['id']] ?? null) : null;

                if ($camera === null) {
                    continue;
                }

                if (! $date) {
                    unset($camera['taken_at']);
                }

                $media[$i]['camera'] = $camera;
            }
        }

        $status['media_attachments'] = $media;

        return $status;
    }
}
