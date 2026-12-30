<?php

namespace App\Services;

use App\Models\Profile;
use App\Models\SensitiveProfile;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

class SensitiveProfileService
{
    public const LABELS = ['nudity', 'sexual', 'violence', 'other'];

    public const NOTE_MAX = 40;

    public const CACHE_KEY = 'pf:sensitive-profiles:v1';

    private const MEMO = 'pixelfed.sensitive-profiles.memo';

    private const MEMO_SECONDS = 5;

    public static function all(): array
    {
        $memo = app()->bound(self::MEMO) ? app(self::MEMO) : null;

        if (is_array($memo) && microtime(true) - $memo['at'] < self::MEMO_SECONDS) {
            return $memo['data'];
        }

        $data = Cache::rememberForever(self::CACHE_KEY, fn () => SensitiveProfile::query()
            ->get()
            ->mapWithKeys(fn (SensitiveProfile $row) => [(int) $row->profile_id => self::present($row)])
            ->all());

        app()->instance(self::MEMO, ['at' => microtime(true), 'data' => $data]);

        return $data;
    }

    public static function ids(): array
    {
        return array_keys(self::all());
    }

    public static function lookup(): array
    {
        return array_fill_keys(self::ids(), true);
    }

    public static function has(mixed $profileId): bool
    {
        return is_numeric($profileId) && isset(self::all()[(int) $profileId]);
    }

    public static function labels(mixed $profileId): ?array
    {
        return is_numeric($profileId) ? (self::all()[(int) $profileId] ?? null) : null;
    }

    public static function present(SensitiveProfile $row): array
    {
        return [
            'labels' => array_values(array_filter(self::LABELS, fn (string $label) => (bool) $row->{$label})),
            'note' => $row->other && filled($row->note) ? (string) $row->note : null,
        ];
    }

    public static function sanitize(mixed $labels): array
    {
        return is_array($labels) ? array_values(array_intersect(self::LABELS, $labels)) : [];
    }

    public static function set(Profile $profile, array $labels, ?string $note, ?int $actorId = null): array
    {
        $labels = self::sanitize($labels);
        $row = SensitiveProfile::query()->firstOrNew(['profile_id' => $profile->id]);

        foreach (self::LABELS as $label) {
            $row->{$label} = in_array($label, $labels, true);
        }

        $row->note = in_array('other', $labels, true) && filled($note) ? mb_substr(trim((string) $note), 0, self::NOTE_MAX) : null;
        $row->set_by = $actorId;
        $row->save();

        if (! $profile->cw) {
            $profile->cw = true;
            $profile->save();
        }

        self::flush((int) $profile->id);

        return self::present($row);
    }

    public static function clear(Profile $profile): void
    {
        SensitiveProfile::query()->where('profile_id', $profile->id)->delete();

        self::flush((int) $profile->id);
    }

    public static function flush(int $profileId): void
    {
        app()->forgetInstance(self::MEMO);
        Cache::forget(self::CACHE_KEY);
        AccountService::del($profileId);
        PortfolioService::forgetLink($profileId);
    }

    public static function markStatus(array $status): array
    {
        if (self::has(data_get($status, 'account.id'))) {
            $status['sensitive'] = true;
        }

        if (isset($status['reblog']) && is_array($status['reblog']) && self::has(data_get($status, 'reblog.account.id'))) {
            $status['reblog']['sensitive'] = true;
        }

        return $status;
    }

    public static function guestWall(int $profileId, ?string $acct = null): JsonResponse
    {
        return response()->json([
            'error' => 'sensitive_profile',
            'message' => 'Log in to see this profile.',
            'acct' => $acct,
            'sensitive_profile' => self::labels($profileId),
        ], 403);
    }

    public static function abortForGuest(mixed $viewer, mixed $profileId, ?string $acct = null): void
    {
        if ($viewer === null && self::has($profileId)) {
            throw new HttpResponseException(self::guestWall((int) $profileId, $acct));
        }
    }
}
