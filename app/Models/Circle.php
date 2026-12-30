<?php

namespace App\Models;

use App\Services\CircleService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $profile_id
 * @property string|null $name
 * @property string|null $description
 * @property string $scope
 * @property int $bcc
 * @property int $active
 * @property int $members_count
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $last_status_at
 * @property Carbon|null $fetched_at
 * @property-read Collection<int, Profile> $members
 * @property-read int|null $members_count
 * @property-read Profile|null $owner
 *
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Circle newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Circle newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Circle query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Circle whereActive($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Circle whereBcc($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Circle whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Circle whereDescription($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Circle whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Circle whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Circle whereProfileId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Circle whereScope($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Circle whereUpdatedAt($value)
 *
 * @mixin \Eloquent
 */
class Circle extends Model
{
    public const MAX_MEMBERS = 25;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'profile_id' => 'integer',
            'members_count' => 'integer',
            'last_status_at' => 'datetime',
            'fetched_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn (self $circle) => CircleService::forgetCircle($circle->id));
        static::deleted(fn (self $circle) => CircleService::forgetCircle($circle->id));
    }

    public function isLocal(): bool
    {
        return $this->remote_url === null;
    }

    public function collectionUrl(): ?string
    {
        if (! $this->isLocal()) {
            return $this->remote_url;
        }

        $owner = $this->owner;

        return $owner ? $owner->permalink('/circles/'.$this->id) : null;
    }

    public function members()
    {
        return $this->hasManyThrough(
            Profile::class,
            CircleProfile::class,
            'circle_id',
            'id',
            'id',
            'profile_id'
        );
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(CircleProfile::class);
    }

    public function owner()
    {
        return $this->belongsTo(Profile::class, 'profile_id');
    }

    public function url()
    {
        return url("/i/circle/show/{$this->id}");
    }
}
