<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Announcement extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'buttons' => 'array',
            'accounts_created_before' => 'datetime',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'active' => 'boolean',
        ];
    }

    public function responses(): HasMany
    {
        return $this->hasMany(AnnouncementResponse::class);
    }
}
