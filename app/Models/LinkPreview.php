<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * @property int $id
 * @property string $url
 * @property string $url_hash
 * @property string $host
 * @property string|null $kind
 * @property int|null $object_id
 * @property int|null $parent_id
 * @property string $state
 * @property string|null $error
 * @property string|null $title
 * @property string|null $description
 * @property string|null $site_name
 * @property string|null $image_disk
 * @property string|null $image_path
 * @property string|null $image_url
 * @property int|null $image_width
 * @property int|null $image_height
 * @property string|null $blurhash
 * @property int $failures
 * @property Carbon|null $fetched_at
 * @property Carbon|null $refresh_after
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LinkPreview newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LinkPreview newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LinkPreview query()
 *
 * @mixin \Eloquent
 */
class LinkPreview extends Model
{
    public const string PENDING = 'pending';

    public const string READY = 'ready';

    public const string FAILED = 'failed';

    public const string LINK = 'link';

    public const array OBJECTS = ['status', 'group', 'group_post', 'collection', 'starter_kit', 'account'];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'object_id' => 'integer',
            'parent_id' => 'integer',
            'image_width' => 'integer',
            'image_height' => 'integer',
            'failures' => 'integer',
            'fetched_at' => 'datetime',
            'refresh_after' => 'datetime',
        ];
    }

    /**
     * @return HasMany<LinkPreviewUsage, $this>
     */
    public function usages(): HasMany
    {
        return $this->hasMany(LinkPreviewUsage::class);
    }

    public function isReady(): bool
    {
        return $this->state === self::READY;
    }

    public function isObject(): bool
    {
        return in_array($this->kind, self::OBJECTS, true);
    }

    public function imageUrl(): ?string
    {
        if (! $this->image_path) {
            return null;
        }

        $disk = $this->image_disk ?: (string) config('filesystems.default');

        if ($disk === config('filesystems.default')) {
            return url('storage/'.$this->image_path);
        }

        try {
            $files = Storage::disk($disk);

            return $files instanceof FilesystemAdapter ? $files->url('public/'.$this->image_path) : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return array{title: string|null, description: string|null, site_name: string|null, host: string, image: array{url: string, width: int|null, height: int|null, blurhash: string|null}|null}
     */
    public function toCard(): array
    {
        $image = $this->imageUrl();

        return [
            'title' => $this->title,
            'description' => $this->description,
            'site_name' => $this->site_name,
            'host' => $this->host,
            'image' => $image ? [
                'url' => $image,
                'width' => $this->image_width,
                'height' => $this->image_height,
                'blurhash' => $this->blurhash,
            ] : null,
        ];
    }
}
