<?php

namespace App\Models;

use App\Services\CircleService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $owner_id
 * @property int $circle_id
 * @property int $profile_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $muted_at
 *
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CircleProfile newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CircleProfile newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CircleProfile query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CircleProfile whereCircleId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CircleProfile whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CircleProfile whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CircleProfile whereOwnerId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CircleProfile whereProfileId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CircleProfile whereUpdatedAt($value)
 *
 * @mixin \Eloquent
 */
class CircleProfile extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'owner_id' => 'integer',
            'circle_id' => 'integer',
            'profile_id' => 'integer',
            'muted_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn (self $membership) => CircleService::forget($membership->circle_id));
        static::deleted(fn (self $membership) => CircleService::forget($membership->circle_id));
    }

    public function circle(): BelongsTo
    {
        return $this->belongsTo(Circle::class);
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class);
    }
}
