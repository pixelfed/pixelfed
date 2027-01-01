<?php

namespace App\Models;

use App\Services\YearReview\YearReviewService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $profile_id
 * @property int $year
 * @property int $state
 * @property int $progress
 * @property string $timezone
 * @property int $version
 * @property array<string, mixed>|null $payload
 * @property list<array{0: int, 1: int}>|null $hidden
 * @property Carbon|null $built_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Profile|null $profile
 */
class YearReview extends Model
{
    public const int STATE_NEW = 0;

    public const int STATE_QUEUED = 1;

    public const int STATE_BUILDING = 2;

    public const int STATE_READY = 3;

    public const int STATE_TOO_FEW = 4;

    public const int STATE_FAILED = 5;

    public const array STATES = [
        self::STATE_NEW => 'none',
        self::STATE_QUEUED => 'queued',
        self::STATE_BUILDING => 'building',
        self::STATE_READY => 'ready',
        self::STATE_TOO_FEW => 'too_few',
        self::STATE_FAILED => 'failed',
    ];

    public const array RUNNING = [self::STATE_QUEUED, self::STATE_BUILDING];

    public const array FINISHED = [self::STATE_READY, self::STATE_TOO_FEW];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'profile_id' => 'integer',
            'year' => 'integer',
            'state' => 'integer',
            'progress' => 'integer',
            'version' => 'integer',
            'payload' => 'array',
            'hidden' => 'array',
            'built_at' => 'datetime',
        ];
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class);
    }

    public function getTimezoneAttribute(?string $value): string
    {
        return YearReviewService::timezone($value) ?? 'UTC';
    }

    public function stateName(): string
    {
        return self::STATES[$this->state] ?? 'none';
    }

    public function isRunning(): bool
    {
        return in_array($this->state, self::RUNNING, true);
    }

    public function isFinished(): bool
    {
        return in_array($this->state, self::FINISHED, true);
    }

    public function startsAt(): Carbon
    {
        return Carbon::create($this->year, 1, 1, 0, 0, 0, $this->timezone);
    }

    public function endsAt(): Carbon
    {
        return Carbon::create($this->year + 1, 1, 1, 0, 0, 0, $this->timezone);
    }
}
