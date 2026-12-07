<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $profile_id
 * @property int $group_id
 * @property int $post_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GroupNotificationMute query()
 *
 * @mixin \Eloquent
 */
class GroupNotificationMute extends Model
{
    protected $fillable = ['profile_id', 'group_id', 'post_id'];
}
