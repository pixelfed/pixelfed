<?php

namespace App\Services;

use App\Models\CuratedRegister;
use App\Models\CuratedRegisterActivity;
use App\Services\Admin\AdminOverviewService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class CuratedOnboardingService
{
    public const CONFIRM_DAYS = 7;

    public const STATS_KEY = 'pf:admin:onboarding:stats:v2';

    public static function expiredQuery(): Builder
    {
        return CuratedRegister::query()
            ->where('is_closed', false)
            ->whereNull('email_verified_at')
            ->where('created_at', '<=', now()->subDays(self::CONFIRM_DAYS));
    }

    public static function closeExpired(): int
    {
        $closed = 0;

        self::expiredQuery()->select('id')->chunkById(500, function (Collection $rows) use (&$closed) {
            $closed += CuratedRegister::query()
                ->whereIn('id', $rows->pluck('id'))
                ->where('is_closed', false)
                ->whereNull('email_verified_at')
                ->update([
                    'is_rejected' => true,
                    'is_closed' => true,
                    'action_taken_at' => now(),
                    'updated_at' => now(),
                ]);
        });

        if ($closed > 0) {
            self::forgetStats();
        }

        return $closed;
    }

    public static function releaseClosedUnverified(?string $email, ?string $username): void
    {
        if (blank($email) && blank($username)) {
            return;
        }

        DB::transaction(function () use ($email, $username) {
            $ids = CuratedRegister::query()
                ->where('is_closed', true)
                ->whereNull('email_verified_at')
                ->where(function ($query) use ($email, $username) {
                    $query->when(filled($email), fn ($q) => $q->orWhere('email', $email))
                        ->when(filled($username), fn ($q) => $q->orWhere('username', $username));
                })
                ->pluck('id');

            if ($ids->isEmpty()) {
                return;
            }

            CuratedRegisterActivity::query()->whereIn('register_id', $ids)->delete();
            CuratedRegister::query()->whereIn('id', $ids)->delete();
        });
    }

    public static function staffWait(CuratedRegister $record, iterable $activities): ?int
    {
        $start = $record->email_verified_at ?? $record->created_at;
        $end = $record->action_taken_at;

        if (! $start || ! $end) {
            return null;
        }

        $total = 0;
        $since = $start;

        foreach ($activities as $activity) {
            $at = $activity->created_at;
            if (! $at || $at->lessThan($start) || $at->greaterThan($end)) {
                continue;
            }

            $fromStaff = (bool) $activity->from_admin || $activity->type === 'request_details';
            $fromApplicant = (bool) $activity->from_user || $activity->type === 'user_response';

            if ($fromStaff && $since !== null) {
                $total += max(0, $at->getTimestamp() - $since->getTimestamp());
                $since = null;
            } elseif ($fromApplicant && $since === null) {
                $since = $at;
            }
        }

        if ($since !== null) {
            $total += max(0, $end->getTimestamp() - $since->getTimestamp());
        }

        return $total;
    }

    public static function averageWait(Collection $records): ?int
    {
        if ($records->isEmpty()) {
            return null;
        }

        $activities = CuratedRegisterActivity::query()
            ->whereIn('register_id', $records->pluck('id'))
            ->whereIn('type', ['request_details', 'user_response'])
            ->orderBy('created_at')
            ->orderBy('id')
            ->get(['register_id', 'type', 'from_admin', 'from_user', 'created_at'])
            ->groupBy('register_id');

        $waits = $records
            ->map(fn (CuratedRegister $record) => self::staffWait($record, $activities->get($record->id, collect())))
            ->filter(fn ($wait) => $wait !== null);

        return $waits->isEmpty() ? null : (int) round($waits->avg());
    }

    public static function forgetStats(): void
    {
        Cache::forget(self::STATS_KEY);
        AdminOverviewService::forgetCounts();
    }
}
