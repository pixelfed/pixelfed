<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SensitiveProfile extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'nudity' => 'boolean',
            'sexual' => 'boolean',
            'violence' => 'boolean',
            'other' => 'boolean',
        ];
    }
}
