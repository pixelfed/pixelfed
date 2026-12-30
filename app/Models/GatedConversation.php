<?php

namespace App\Models;

use App\Services\GatedConversationService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property array<string, mixed>|null $audience
 */
class GatedConversation extends Model
{
    public const POLICY_ANYONE = 0;

    public const POLICY_FOLLOWERS = 1;

    public const POLICY_FOLLOWING = 2;

    public const POLICY_MENTIONED = 3;

    public const POLICY_CIRCLE = 4;

    public const POLICY_OPEN = 5;

    public const POLICIES = [
        'anyone' => self::POLICY_ANYONE,
        'followers' => self::POLICY_FOLLOWERS,
        'following' => self::POLICY_FOLLOWING,
        'mentioned' => self::POLICY_MENTIONED,
        'circle' => self::POLICY_CIRCLE,
        'open' => self::POLICY_OPEN,
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'status_id' => 'integer',
            'conversation_sequence' => 'integer',
            'profile_id' => 'integer',
            'circle_id' => 'integer',
            'reply_policy' => 'integer',
            'hide_new_accounts' => 'boolean',
            'locked_at' => 'datetime',
            'comments_count' => 'integer',
            'synced_at' => 'datetime',
            'audience' => 'array',
            'delivery_inboxes' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn (self $conversation) => GatedConversationService::forget($conversation->status_id));
        static::deleted(fn (self $conversation) => GatedConversationService::forget($conversation->status_id));
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(Status::class);
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class);
    }

    public function circle(): BelongsTo
    {
        return $this->belongsTo(Circle::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(GatedComment::class, 'conversation_id');
    }

    public function policyName(): string
    {
        return array_search($this->reply_policy, self::POLICIES, true) ?: 'followers';
    }

    public function isLocked(): bool
    {
        return $this->locked_at !== null;
    }

    public function isLocal(): bool
    {
        return $this->container_url === null;
    }
}
