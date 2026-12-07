<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $profile_id
 * @property string $name
 * @property string|null $description
 * @property string|null $language
 * @property string|null $topic
 * @property bool $sensitive
 * @property bool $discoverable
 * @property string $layout
 * @property Carbon|null $hidden_at
 * @property bool $staff_sensitive
 * @property int $follows_count
 * @property string|null $uri
 * @property string|null $remote_url
 * @property string|null $domain
 * @property bool $remote_sensitive
 * @property string|null $remote_hash
 * @property Carbon|null $last_fetched_at
 * @property Carbon|null $last_viewed_at
 * @property Carbon|null $fetch_failed_at
 * @property int $opens_count
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Profile|null $profile
 */
class StarterKit extends Model
{
    public const string LAYOUT_LIST = 'list';

    public const string LAYOUT_CARDS = 'cards';

    public const string LAYOUT_FACES = 'faces';

    public const array LAYOUTS = [self::LAYOUT_LIST, self::LAYOUT_CARDS, self::LAYOUT_FACES];

    public $incrementing = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'sensitive' => 'boolean',
            'discoverable' => 'boolean',
            'hidden_at' => 'datetime',
            'staff_sensitive' => 'boolean',
            'follows_count' => 'integer',
            'remote_sensitive' => 'boolean',
            'last_fetched_at' => 'datetime',
            'last_viewed_at' => 'datetime',
            'fetch_failed_at' => 'datetime',
            'opens_count' => 'integer',
        ];
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(StarterKitItem::class);
    }

    public function isRemote(): bool
    {
        return $this->uri !== null;
    }

    public function url(): string
    {
        return url('/kits/'.$this->id);
    }
}
