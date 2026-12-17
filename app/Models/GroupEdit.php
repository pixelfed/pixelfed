<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $group_id
 * @property int $profile_id
 * @property string $item_type
 * @property int $item_id
 * @property string|null $caption
 * @property string|null $title
 * @property string|null $spoiler_text
 * @property bool $is_nsfw
 * @property array<int, array{id: string, description: string|null}>|null $media
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class GroupEdit extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'is_nsfw' => 'boolean',
            'media' => 'array',
        ];
    }
}
