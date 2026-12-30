<?php

namespace App\Models;

use App\HasSnowflakePrimary;
use App\Services\Groups\GroupApiService;
use App\Services\Groups\GroupPollService;
use App\Services\Groups\GroupPostSearchEngine;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Laravel\Scout\EngineManager;
use Laravel\Scout\Engines\DatabaseEngine;
use Laravel\Scout\Searchable;

/**
 * @property int $id
 * @property int $group_id
 * @property int|null $profile_id
 * @property string|null $type
 * @property string|null $remote_url
 * @property int|null $reply_count
 * @property Status|null $status
 * @property string|null $metadata
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property string|null $caption
 * @property string|null $rendered
 * @property string|null $title
 * @property string|null $visibility
 * @property int $is_nsfw
 * @property int $likes_count
 * @property string|null $cw_summary
 * @property string|null $language
 * @property string|null $media_ids
 * @property int $comments_disabled
 * @property Carbon|null $edited_at
 * @property Carbon|null $pinned_at
 * @property-read Group|null $group
 * @property-read Profile|null $profile
 *
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GroupPost newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GroupPost newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GroupPost query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GroupPost whereCaption($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GroupPost whereCommentsDisabled($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GroupPost whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GroupPost whereCwSummary($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GroupPost whereGroupId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GroupPost whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GroupPost whereIsNsfw($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GroupPost whereLikesCount($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GroupPost whereMediaIds($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GroupPost whereMetadata($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GroupPost whereProfileId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GroupPost whereRemoteUrl($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GroupPost whereReplyCount($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GroupPost whereStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GroupPost whereType($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GroupPost whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GroupPost whereVisibility($value)
 *
 * @mixin \Eloquent
 */
class GroupPost extends Model
{
    use HasFactory, HasSnowflakePrimary, Searchable;

    /**
     * Indicates if the IDs are auto-incrementing.
     *
     * @var bool
     */
    public $incrementing = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'edited_at' => 'datetime',
            'pinned_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::deleted(function (GroupPost $post) {
            GroupPollService::forget($post->id);
        });
    }

    public function poll()
    {
        return $this->hasOne(GroupPoll::class, 'group_post_id');
    }

    public function mediaPath(): string
    {
        return 'public/g/_v1/'.$this->group_id.'/'.$this->id;
    }

    public function group()
    {
        return $this->belongsTo(Group::class);
    }

    public function status()
    {
        return $this->belongsTo(Status::class);
    }

    public function profile()
    {
        return $this->belongsTo(Profile::class);
    }

    public function url(): string
    {
        return '/groups/'.$this->group_id.'/p/'.$this->id;
    }

    public function searchableUsing()
    {
        $engine = app(EngineManager::class)->engine();

        return $engine instanceof DatabaseEngine ? app(GroupPostSearchEngine::class) : $engine;
    }

    public function shouldBeSearchable(): bool
    {
        return in_array($this->type, GroupApiService::POST_TYPES, true);
    }

    public function searchIndexShouldBeUpdated(): bool
    {
        if ($this->searchableUsing() instanceof DatabaseEngine) {
            return false;
        }

        return $this->wasRecentlyCreated || $this->wasChanged(['group_id', 'profile_id', 'type', 'title', 'caption', 'created_at']);
    }

    public function toSearchableArray(): array
    {
        return [
            'id' => (string) $this->id,
            'group_id' => (int) $this->group_id,
            'profile_id' => (int) $this->profile_id,
            'type' => (string) $this->type,
            'title' => (string) $this->title,
            'caption' => html_entity_decode((string) $this->caption, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            'author' => $this->exists ? (string) $this->profile?->username : '',
            'created_at' => $this->created_at?->getTimestamp() ?? 0,
        ];
    }

    protected function makeAllSearchableUsing(Builder $query)
    {
        return $query->with('profile');
    }
}
