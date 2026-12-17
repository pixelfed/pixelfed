<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $collection_id
 * @property int $position
 * @property string $uri
 * @property string $uri_hash
 * @property int|null $status_id
 * @property int $attempts
 */
class RemoteCollectionItem extends Model
{
    protected $fillable = [
        'collection_id',
        'position',
        'uri',
        'uri_hash',
        'status_id',
        'attempts',
    ];

    public function collection()
    {
        return $this->belongsTo(Collection::class);
    }
}
