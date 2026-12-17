<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StatusFetcher extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'fetched_at' => 'datetime',
        ];
    }
}
