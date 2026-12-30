<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int|null $profile_id
 * @property int|null $actor_id
 * @property string|null $reason
 * @property string|null $staff_note
 * @property bool $appealable
 * @property Carbon|null $ends_at
 * @property Carbon|null $lifted_at
 * @property int|null $lifted_by
 * @property string|null $lifted_via
 * @property Carbon|null $deletion_requested_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $user
 * @property-read User|null $actor
 * @property-read User|null $lifter
 * @property-read Collection<int, AccountSuspensionAppeal> $appeals
 */
class AccountSuspension extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'appealable' => 'boolean',
            'ends_at' => 'datetime',
            'lifted_at' => 'datetime',
            'deletion_requested_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function lifter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lifted_by');
    }

    public function appeals(): HasMany
    {
        return $this->hasMany(AccountSuspensionAppeal::class, 'suspension_id');
    }
}
