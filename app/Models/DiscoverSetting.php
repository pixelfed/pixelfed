<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $profile_id
 * @property bool $personalized
 * @property Carbon|null $intro_seen_at
 * @property Carbon|null $reset_at
 * @property Carbon|null $personal_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class DiscoverSetting extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'personalized' => 'boolean',
            'show_own_posts' => 'boolean',
            'in_navigation' => 'boolean',
            'intro_seen_at' => 'datetime',
            'reset_at' => 'datetime',
            'personal_at' => 'datetime',
        ];
    }
}
