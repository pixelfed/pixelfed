<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $profile_id
 * @property int $group_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GroupDiscoverHide query()
 *
 * @mixin \Eloquent
 */
class GroupDiscoverHide extends Model
{
    protected $fillable = ['profile_id', 'group_id'];
}
