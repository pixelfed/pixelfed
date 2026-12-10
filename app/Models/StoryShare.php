<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $story_id
 * @property int $status_id
 * @property int|null $status_id
 * @property int|null $group_post_id
 * @property int $status_profile_id
 * @property int $profile_id
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 *
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StoryShare query()
 *
 * @mixin \Eloquent
 */
class StoryShare extends Model
{
    protected $fillable = ['story_id', 'status_id', 'group_post_id', 'status_profile_id', 'profile_id'];

    protected function casts(): array
    {
        return [
            'story_id' => 'integer',
            'status_id' => 'integer',
            'group_post_id' => 'integer',
            'status_profile_id' => 'integer',
            'profile_id' => 'integer',
        ];
    }
}
