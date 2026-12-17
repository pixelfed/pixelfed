<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $starter_kit_id
 * @property int $profile_id
 * @property int $position
 * @property int $state
 * @property string|null $activity_uri
 * @property string|null $approval_uri
 * @property int|null $feature_authorization_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read StarterKit|null $kit
 * @property-read Profile|null $profile
 */
class StarterKitItem extends Model
{
    public const int STATE_PENDING = 0;

    public const int STATE_ACCEPTED = 1;

    public const int STATE_REJECTED = 2;

    public const int STATE_REVOKED = 3;

    public const array STATES = [
        self::STATE_PENDING => 'pending',
        self::STATE_ACCEPTED => 'accepted',
        self::STATE_REJECTED => 'rejected',
        self::STATE_REVOKED => 'revoked',
    ];

    public $incrementing = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'state' => 'integer',
        ];
    }

    public function kit(): BelongsTo
    {
        return $this->belongsTo(StarterKit::class, 'starter_kit_id');
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class);
    }

    public function stateName(): string
    {
        return self::STATES[$this->state] ?? 'pending';
    }

    public function isAccepted(): bool
    {
        return $this->state === self::STATE_ACCEPTED;
    }

    public function isPending(): bool
    {
        return $this->state === self::STATE_PENDING;
    }
}
