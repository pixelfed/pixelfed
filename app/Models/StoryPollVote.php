<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $story_id
 * @property int $profile_id
 * @property int $choice
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 *
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StoryPollVote query()
 *
 * @mixin \Eloquent
 */
class StoryPollVote extends Model
{
    protected $fillable = ['story_id', 'profile_id', 'choice'];

    protected function casts(): array
    {
        return [
            'story_id' => 'integer',
            'profile_id' => 'integer',
            'choice' => 'integer',
        ];
    }
}
