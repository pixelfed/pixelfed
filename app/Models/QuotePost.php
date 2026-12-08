<?php

namespace App\Models;

use App\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $status_id
 * @property int $profile_id
 * @property int|null $quoted_status_id
 * @property int|null $quoted_profile_id
 * @property string $quoted_url
 * @property string $state
 * @property string|null $approval_url
 * @property string|null $request_url
 * @property int|null $quote_authorization_id
 * @property Carbon|null $verified_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Status|null $status
 * @property-read Status|null $quotedStatus
 * @property-read Profile|null $profile
 *
 * @method static \Illuminate\Database\Eloquent\Builder<static>|QuotePost newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|QuotePost newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|QuotePost query()
 *
 * @mixin \Eloquent
 */
class QuotePost extends Model
{
    use HasSnowflakePrimary;

    public const STATE_PENDING = 'pending';

    public const STATE_ACCEPTED = 'accepted';

    public const STATE_REJECTED = 'rejected';

    public const STATE_REVOKED = 'revoked';

    public $incrementing = false;

    protected $keyType = 'int';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'verified_at' => 'datetime',
        ];
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(Status::class, 'status_id');
    }

    public function quotedStatus(): BelongsTo
    {
        return $this->belongsTo(Status::class, 'quoted_status_id');
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class, 'profile_id');
    }

    public function isPending(): bool
    {
        return $this->state === self::STATE_PENDING;
    }

    public function isAccepted(): bool
    {
        return $this->state === self::STATE_ACCEPTED;
    }

    public function isLive(): bool
    {
        return in_array($this->state, [self::STATE_PENDING, self::STATE_ACCEPTED], true);
    }
}
