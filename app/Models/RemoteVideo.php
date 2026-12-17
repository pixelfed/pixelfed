<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RemoteVideo extends Model
{
    public const STATUS_TYPE = 'video:remote';

    public const PROVIDER_PEERTUBE = 'peertube';

    public const COMMENTS_OPEN = 1;

    public const COMMENTS_OFF = 2;

    public const COMMENTS_APPROVAL = 3;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'thumbnail_width' => 'integer',
            'thumbnail_height' => 'integer',
            'aspect_ratio' => 'float',
            'duration' => 'integer',
            'is_live' => 'boolean',
            'views' => 'integer',
            'comments_policy' => 'integer',
        ];
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(Status::class);
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class);
    }

    public function channel(): BelongsTo
    {
        return $this->belongsTo(Profile::class, 'channel_profile_id');
    }
}
