<?php

namespace App\Services;

use App\Exceptions\StarterKitException;
use App\Models\Profile;
use App\Models\StarterKit;
use App\Models\StarterKitReport;
use Illuminate\Support\Facades\Cache;

class StarterKitReportService
{
    public const array TYPES = ['spam', 'sensitive', 'abusive', 'scam', 'impersonation', 'other'];

    public const array LABELS = [
        'spam' => 'Spam',
        'sensitive' => 'Sensitive content that is not marked',
        'abusive' => 'Abusive or harmful',
        'scam' => 'Scam or fraud',
        'impersonation' => 'Impersonation',
        'other' => 'Something else',
    ];

    public const int NOTE_LIMIT = 500;

    public const int HOURLY_LIMIT = 10;

    private const string LIMIT_KEY = 'pf:services:starter-kit-reports:';

    public static function store(StarterKit $kit, Profile $reporter, string $type, ?string $note): StarterKitReport
    {
        if ((int) $kit->profile_id === (int) $reporter->id) {
            throw new StarterKitException('You cannot report your own starter kit.', 422);
        }

        if (StarterKitReport::query()->where('starter_kit_id', $kit->id)->where('profile_id', $reporter->id)->where('open', true)->exists()) {
            throw new StarterKitException('You already reported this starter kit.', 409);
        }

        $key = self::LIMIT_KEY.$reporter->id;
        Cache::add($key, 0, now()->addHour());

        if ((int) Cache::increment($key) > self::HOURLY_LIMIT) {
            throw new StarterKitException('You have sent a lot of reports. Try again later.', 429);
        }

        $note = $note !== null ? trim($note) : null;

        return StarterKitReport::query()->create([
            'starter_kit_id' => $kit->id,
            'profile_id' => $reporter->id,
            'type' => $type,
            'note' => $note === '' ? null : mb_substr($note, 0, self::NOTE_LIMIT),
            'open' => true,
        ]);
    }

    public static function close(StarterKit $kit, string $outcome, ?int $handledBy = null): int
    {
        return StarterKitReport::query()
            ->where('starter_kit_id', $kit->id)
            ->where('open', true)
            ->update(['open' => false, 'outcome' => $outcome, 'handled_by' => $handledBy, 'handled_at' => now(), 'updated_at' => now()]);
    }

    /**
     * @param  array<int, int|string>  $kitIds
     * @return array<int, int>
     */
    public static function openCounts(array $kitIds): array
    {
        if ($kitIds === []) {
            return [];
        }

        return StarterKitReport::query()
            ->whereIn('starter_kit_id', $kitIds)
            ->where('open', true)
            ->selectRaw('starter_kit_id, count(*) as total')
            ->groupBy('starter_kit_id')
            ->pluck('total', 'starter_kit_id')
            ->mapWithKeys(fn ($total, $id) => [(int) $id => (int) $total])
            ->all();
    }

    /**
     * @param  array<int, int>  $users
     * @return array{reasons: list<array{type: string, label: string, count: int}>, reports: list<array<string, mixed>>}
     */
    public static function details(StarterKit $kit, array $users = []): array
    {
        $open = StarterKitReport::query()->where('starter_kit_id', $kit->id)->where('open', true)->orderByDesc('id')->limit(50)->get();

        $reasons = $open->countBy('type')
            ->sortDesc()
            ->map(fn (int $count, string $type) => ['type' => $type, 'label' => self::LABELS[$type] ?? ucfirst($type), 'count' => $count])
            ->values()
            ->all();

        $reports = $open->map(function (StarterKitReport $report) use ($users) {
            $account = AccountService::get($report->profile_id, true);

            return [
                'id' => (string) $report->id,
                'type' => $report->type,
                'label' => self::LABELS[$report->type] ?? ucfirst($report->type),
                'note' => $report->note,
                'created_at' => $report->created_at?->toJSON(),
                'reporter' => $account ? [
                    'id' => (string) $account['id'],
                    'acct' => $account['acct'] ?? $account['username'] ?? null,
                    'avatar' => $account['avatar'] ?? null,
                    'user_id' => isset($users[$report->profile_id]) ? (string) $users[$report->profile_id] : null,
                ] : null,
            ];
        })->values()->all();

        return ['reasons' => $reasons, 'reports' => $reports];
    }
}
