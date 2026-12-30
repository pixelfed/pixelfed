<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $user_id
 * @property bool $weekly_digest
 * @property bool $inactive_reminder
 * @property Carbon|null $digest_sent_at
 * @property Carbon|null $inactive_sent_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $user
 *
 * @mixin \Eloquent
 */
class EmailPreference extends Model
{
    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $guarded = [];

    protected $attributes = [
        'weekly_digest' => false,
        'inactive_reminder' => true,
    ];

    protected function casts(): array
    {
        return [
            'weekly_digest' => 'boolean',
            'inactive_reminder' => 'boolean',
            'digest_sent_at' => 'datetime',
            'inactive_sent_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
