<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $link_preview_id
 * @property string $linkable_type
 * @property int $linkable_id
 * @property int $position
 * @property-read LinkPreview|null $preview
 *
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LinkPreviewUsage newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LinkPreviewUsage newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LinkPreviewUsage query()
 *
 * @mixin \Eloquent
 */
class LinkPreviewUsage extends Model
{
    public const string DM_MESSAGE = 'dm_message';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'link_preview_id' => 'integer',
            'linkable_id' => 'integer',
            'position' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<LinkPreview, $this>
     */
    public function preview(): BelongsTo
    {
        return $this->belongsTo(LinkPreview::class, 'link_preview_id');
    }
}
