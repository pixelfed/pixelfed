<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $starter_kit_id
 * @property int $position
 * @property string $uri
 * @property string $uri_hash
 * @property string|null $stamp
 * @property int|null $profile_id
 * @property int $attempts
 */
class RemoteStarterKitItem extends Model
{
    protected $fillable = [
        'starter_kit_id',
        'position',
        'uri',
        'uri_hash',
        'stamp',
        'profile_id',
        'attempts',
    ];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'profile_id' => 'integer',
            'attempts' => 'integer',
        ];
    }
}
