<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string $action
 * @property string|null $target_type
 * @property int|null $target_id
 * @property array<string, mixed>|null $meta
 * @property Carbon|null $created_at
 * @property-read User|null $user
 *
 * @method static Builder<static>|AdminAuditLog newModelQuery()
 * @method static Builder<static>|AdminAuditLog newQuery()
 * @method static Builder<static>|AdminAuditLog query()
 *
 * @mixin \Eloquent
 */
class AdminAuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'meta' => 'array',
            'target_id' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
