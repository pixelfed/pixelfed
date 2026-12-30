<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $profile_id
 * @property CarbonInterface $sent_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GroupLikeDigest query()
 *
 * @mixin \Eloquent
 */
class GroupLikeDigest extends Model
{
    protected $primaryKey = 'profile_id';

    public $incrementing = false;

    protected $fillable = ['profile_id', 'sent_at'];

    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
        ];
    }
}
