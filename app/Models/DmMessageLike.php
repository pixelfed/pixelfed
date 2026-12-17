<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DmMessageLike extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'unread' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (DmMessageLike $like) {
            if ($like->isDirty('ap_activity_id')) {
                $like->ap_activity_hash = $like->ap_activity_id ? DmMessage::hashUri($like->ap_activity_id) : null;
            }
        });
    }

    protected function scopeWhereActivityId(Builder $query, string $id): Builder
    {
        return $query->where('ap_activity_hash', DmMessage::hashUri($id));
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(DmMessage::class, 'message_id');
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class, 'profile_id');
    }

    public function activityId(): string
    {
        return $this->ap_activity_id ?: url('/i/dm/likes/'.$this->id);
    }
}
