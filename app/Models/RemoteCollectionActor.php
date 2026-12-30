<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $profile_id
 * @property string|null $collections_url
 * @property string|null $pinned_url
 * @property list<string>|null $pinned_ids
 * @property CarbonInterface|null $collections_synced_at
 * @property CarbonInterface|null $pinned_synced_at
 * @property string|null $kits_url
 * @property CarbonInterface|null $kits_synced_at
 */
class RemoteCollectionActor extends Model
{
    protected $fillable = [
        'profile_id',
        'collections_url',
        'pinned_url',
        'pinned_ids',
        'collections_synced_at',
        'pinned_synced_at',
        'kits_url',
        'kits_synced_at',
    ];

    protected function casts(): array
    {
        return [
            'pinned_ids' => 'array',
            'collections_synced_at' => 'datetime',
            'pinned_synced_at' => 'datetime',
            'kits_synced_at' => 'datetime',
        ];
    }

    public function profile()
    {
        return $this->belongsTo(Profile::class);
    }
}
