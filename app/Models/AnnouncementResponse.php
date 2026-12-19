<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AnnouncementResponse extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    public function announcement(): BelongsTo
    {
        return $this->belongsTo(Announcement::class);
    }
}
