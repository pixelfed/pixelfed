<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $group_id
 * @property string $kind
 * @property int $item_id
 * @property string $source_url
 * @property string|null $disk
 * @property string|null $path
 * @property string|null $url
 * @property int $size
 * @property bool $failed
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 *
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GroupImageCopy query()
 *
 * @mixin \Eloquent
 */
class GroupImageCopy extends Model
{
    protected $fillable = ['group_id', 'kind', 'item_id', 'source_url', 'disk', 'path', 'url', 'size', 'failed'];

    protected function casts(): array
    {
        return [
            'group_id' => 'integer',
            'item_id' => 'integer',
            'size' => 'integer',
            'failed' => 'boolean',
        ];
    }
}
