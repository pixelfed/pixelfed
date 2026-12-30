<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GroupPoll extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'group_id' => 'integer',
            'group_post_id' => 'integer',
            'profile_id' => 'integer',
            'options' => 'array',
            'counts' => 'array',
            'multiple' => 'boolean',
            'voters_count' => 'integer',
            'expires_at' => 'datetime',
            'closed_at' => 'datetime',
            'remote' => 'boolean',
        ];
    }

    public function votes(): HasMany
    {
        return $this->hasMany(GroupPollVote::class);
    }

    public function ended(): bool
    {
        return $this->closed_at !== null || ($this->expires_at !== null && $this->expires_at->isPast());
    }
}
