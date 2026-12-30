<?php

namespace App\Models;

use App\HasSnowflakePrimary;
use App\Services\GatedConversationService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property Carbon|null $decided_at
 */
class GatedComment extends Model
{
    use HasSnowflakePrimary;

    public const STATE_PENDING = 0;

    public const STATE_ADMITTED = 1;

    public const STATE_DECLINED = 2;

    public const STATE_REMOVED = 3;

    public const STATE_WITHDRAWN = 4;

    public const STATES = [
        'pending' => self::STATE_PENDING,
        'admitted' => self::STATE_ADMITTED,
        'declined' => self::STATE_DECLINED,
        'removed' => self::STATE_REMOVED,
        'withdrawn' => self::STATE_WITHDRAWN,
    ];

    public $incrementing = false;

    protected $keyType = 'int';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'conversation_id' => 'integer',
            'status_id' => 'integer',
            'conversation_sequence' => 'integer',
            'profile_id' => 'integer',
            'state' => 'integer',
            'payload' => 'array',
            'comment_revision' => 'integer',
            'delivery_inboxes' => 'array',
            'verified_at' => 'datetime',
            'event_at' => 'datetime',
            'decided_at' => 'datetime',
            'decided_by' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn (self $comment) => GatedConversationService::forgetComment($comment->status_id));
        static::deleted(fn (self $comment) => GatedConversationService::forgetComment($comment->status_id));
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(GatedConversation::class, 'conversation_id');
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(Status::class);
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class);
    }

    public function hasSignedRevision(): bool
    {
        return $this->verified_at !== null
            && ($this->payload['id'] ?? null) === $this->object_url
            && ($this->payload['commentRevision'] ?? null) === $this->comment_revision
            && is_string($this->payload['proof']['proofValue'] ?? null);
    }

    public function stateName(): string
    {
        return array_search($this->state, self::STATES, true) ?: 'pending';
    }

    public function isAdmitted(): bool
    {
        return $this->state === self::STATE_ADMITTED;
    }

    public function isPending(): bool
    {
        return $this->state === self::STATE_PENDING;
    }
}
