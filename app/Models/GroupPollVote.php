<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GroupPollVote extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'group_poll_id' => 'integer',
            'group_post_id' => 'integer',
            'profile_id' => 'integer',
            'choice' => 'integer',
            'named' => 'boolean',
        ];
    }
}
