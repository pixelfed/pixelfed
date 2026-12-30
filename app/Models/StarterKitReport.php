<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $starter_kit_id
 * @property int $profile_id
 * @property string $type
 * @property string|null $note
 * @property bool $open
 * @property string|null $outcome
 * @property int|null $handled_by
 * @property Carbon|null $handled_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Profile|null $profile
 */
class StarterKitReport extends Model
{
    protected $fillable = ['starter_kit_id', 'profile_id', 'type', 'note', 'open', 'outcome', 'handled_by', 'handled_at'];

    protected function casts(): array
    {
        return [
            'starter_kit_id' => 'integer',
            'profile_id' => 'integer',
            'open' => 'boolean',
            'handled_by' => 'integer',
            'handled_at' => 'datetime',
        ];
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class);
    }
}
