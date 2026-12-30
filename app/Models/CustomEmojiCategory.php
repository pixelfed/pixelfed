<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property bool $disabled
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, CustomEmoji> $emoji
 * @property-read int|null $emoji_count
 *
 * @mixin \Eloquent
 */
class CustomEmojiCategory extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'disabled' => 'boolean',
        ];
    }

    public function emoji(): HasMany
    {
        return $this->hasMany(CustomEmoji::class, 'category_id');
    }
}
