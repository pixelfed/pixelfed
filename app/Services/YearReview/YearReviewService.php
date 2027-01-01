<?php

namespace App\Services\YearReview;

use App\Jobs\YearReviewPipeline\BuildYearReview;
use App\Models\YearReview;
use DateTimeZone;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class YearReviewService
{
    public const int MIN_PHOTOS = 3;

    public const int STUCK_MINUTES = 10;

    private const int OPEN_MONTH = 12;

    private const array RENAMED_ZONES = [
        'Africa/Asmera' => 'Africa/Asmara',
        'America/Buenos_Aires' => 'America/Argentina/Buenos_Aires',
        'America/Catamarca' => 'America/Argentina/Catamarca',
        'America/Coral_Harbour' => 'America/Atikokan',
        'America/Cordoba' => 'America/Argentina/Cordoba',
        'America/Godthab' => 'America/Nuuk',
        'America/Indianapolis' => 'America/Indiana/Indianapolis',
        'America/Jujuy' => 'America/Argentina/Jujuy',
        'America/Louisville' => 'America/Kentucky/Louisville',
        'America/Mendoza' => 'America/Argentina/Mendoza',
        'Asia/Calcutta' => 'Asia/Kolkata',
        'Asia/Katmandu' => 'Asia/Kathmandu',
        'Asia/Rangoon' => 'Asia/Yangon',
        'Asia/Saigon' => 'Asia/Ho_Chi_Minh',
        'Atlantic/Faeroe' => 'Atlantic/Faroe',
        'Europe/Kiev' => 'Europe/Kyiv',
        'Pacific/Enderbury' => 'Pacific/Kanton',
        'Pacific/Ponape' => 'Pacific/Pohnpei',
        'Pacific/Truk' => 'Pacific/Chuuk',
    ];

    public static function enabled(): bool
    {
        $value = config_cache('pixelfed.year_review.enabled');

        return $value === null || filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    public static function openYear(): ?int
    {
        $now = now('UTC');
        $year = $now->month >= self::OPEN_MONTH ? $now->year : $now->year - 1;

        return $now->lt(self::closesAt($year)) ? $year : null;
    }

    public static function closesAt(int $year): Carbon
    {
        return Carbon::create($year + 1, 3, 2, 12, 0, 0, 'UTC');
    }

    public static function timezone(?string $name): ?string
    {
        $known = timezone_identifiers_list(DateTimeZone::ALL_WITH_BC);

        foreach ([self::RENAMED_ZONES[$name ?? ''] ?? null, $name] as $zone) {
            if ($zone !== null && in_array($zone, $known, true)) {
                return $zone;
            }
        }

        return null;
    }

    /**
     * @return array{enabled: bool, year: int|null, last_day: string|null, api_version: string}
     */
    public static function config(): array
    {
        $year = self::enabled() ? self::openYear() : null;

        return [
            'enabled' => self::enabled(),
            'year' => $year,
            'last_day' => $year ? self::closesAt($year)->subDay()->toDateString() : null,
            'api_version' => '1.2',
        ];
    }

    /**
     * @return list<array{year: int, state: string, built_at: string|null}>
     */
    public static function years(int $profileId): array
    {
        return YearReview::query()
            ->where('profile_id', $profileId)
            ->orderByDesc('year')
            ->get(['id', 'year', 'state', 'built_at'])
            ->map(fn (YearReview $review) => [
                'year' => $review->year,
                'state' => $review->stateName(),
                'built_at' => $review->built_at?->toJSON(),
            ])
            ->all();
    }

    public static function find(int $profileId, int $year): ?YearReview
    {
        return YearReview::query()->where('profile_id', $profileId)->where('year', $year)->first();
    }

    public static function start(int $profileId, int $year, ?string $timezone = null): YearReview
    {
        $timezone = self::timezone($timezone);

        $review = YearReview::query()->createOrFirst(
            ['profile_id' => $profileId, 'year' => $year],
            ['timezone' => $timezone ?? 'UTC'],
        );

        $claimed = YearReview::query()
            ->whereKey($review->id)
            ->where(fn ($query) => $query
                ->whereNotIn('state', YearReview::RUNNING)
                ->orWhere('updated_at', '<', now()->subMinutes(self::STUCK_MINUTES)))
            ->update([
                'state' => YearReview::STATE_QUEUED,
                'progress' => 0,
                'timezone' => $timezone ?? $review->timezone,
            ]);

        if ($claimed) {
            BuildYearReview::dispatch($review->id);
        }

        return $review->refresh();
    }

    public static function refreshIfOld(YearReview $review): YearReview
    {
        if ($review->updated_at?->gt(now()->subMinutes(self::STUCK_MINUTES))) {
            return $review;
        }

        if ($review->isRunning()) {
            if ($review->payload === null) {
                return self::start($review->profile_id, $review->year);
            }

            $review->update(['state' => self::stateFor($review->payload), 'progress' => 0]);
        }

        if (! $review->isFinished()) {
            return $review;
        }

        if ($review->version !== YearReviewBuilder::VERSION) {
            return self::start($review->profile_id, $review->year);
        }

        $end = $review->endsAt();

        if ($review->built_at === null || $review->built_at->gte($end) || $end->gt(now())) {
            return $review;
        }

        $review->touch();
        BuildYearReview::dispatch($review->id);

        return $review->refresh();
    }

    public static function stateFor(?array $payload): int
    {
        return match (true) {
            $payload === null => YearReview::STATE_FAILED,
            ($payload['totals']['photos'] ?? 0) < self::MIN_PHOTOS => YearReview::STATE_TOO_FEW,
            default => YearReview::STATE_READY,
        };
    }

    public static function hide(YearReview $review, int $photoId): bool
    {
        $pair = collect(self::photos($review))->first(fn (array $pair) => $pair[1] === $photoId);

        if (! $pair) {
            return false;
        }

        self::updateHidden($review, fn (array $hidden) => [
            ...array_filter($hidden, fn (array $item) => ! self::samePost($item, $pair)),
            $pair,
        ]);

        return true;
    }

    public static function unhide(YearReview $review, int $photoId): bool
    {
        $pair = collect($review->hidden ?? [])->first(fn (array $item) => $item[1] === $photoId);

        if (! $pair) {
            return false;
        }

        self::updateHidden($review, fn (array $hidden) => array_filter($hidden, fn (array $item) => ! self::samePost($item, $pair)));

        return true;
    }

    public static function isHidden(YearReview $review, array $pair): bool
    {
        foreach ($review->hidden ?? [] as $item) {
            if (self::samePost($item, $pair)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<array{0: int, 1: int}>
     */
    public static function photos(YearReview $review): array
    {
        $payload = $review->payload ?? [];

        return [
            ...$payload['color']['pool'] ?? [],
            ...$payload['top'] ?? [],
            ...array_merge(...array_column($payload['places']['list'] ?? [], 'pool')),
            ...array_merge(...array_column($payload['collections']['list'] ?? [], 'pool')),
            ...isset($payload['stories']['top']) ? [[0, (int) $payload['stories']['top']]] : [],
        ];
    }

    public static function forget(int $profileId): void
    {
        YearReview::query()->where('profile_id', $profileId)->delete();
    }

    private static function samePost(array $a, array $b): bool
    {
        return $a[0] === $b[0] && ($a[0] !== 0 || $a[1] === $b[1]);
    }

    private static function updateHidden(YearReview $review, callable $change): void
    {
        DB::transaction(function () use ($review, $change) {
            $row = YearReview::query()->lockForUpdate()->findOrFail($review->id);
            $row->update(['hidden' => array_values($change($row->hidden ?? [])) ?: null]);
            $review->hidden = $row->hidden;
        });
    }
}
