<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $suspension_id
 * @property int $user_id
 * @property string $message
 * @property string $status
 * @property int|null $handled_by
 * @property Carbon|null $handled_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read AccountSuspension|null $suspension
 * @property-read User|null $user
 * @property-read User|null $handler
 */
class AccountSuspensionAppeal extends Model
{
    public const OPEN = 'open';

    public const APPROVED = 'approved';

    public const DISMISSED = 'dismissed';

    public const CLOSED = 'closed';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'handled_at' => 'datetime',
        ];
    }

    public function suspension(): BelongsTo
    {
        return $this->belongsTo(AccountSuspension::class, 'suspension_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }
}
