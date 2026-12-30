<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GatedBlock extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'owner_profile_id' => 'integer',
            'conversation_id' => 'integer',
            'target_profile_id' => 'integer',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(Profile::class, 'owner_profile_id');
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(GatedConversation::class, 'conversation_id');
    }

    public function target(): BelongsTo
    {
        return $this->belongsTo(Profile::class, 'target_profile_id');
    }

    public function coversAllPosts(): bool
    {
        return $this->conversation_id === null;
    }
}
