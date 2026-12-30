<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $key
 * @property string $name
 * @property string|null $website
 * @property string|null $redirect
 * @property string $status
 * @property bool $builtin
 * @property string|null $scopes
 * @property int|null $user_id
 * @property int $people
 * @property Carbon|null $people_at
 * @property Carbon|null $last_used_at
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $user
 * @property-read Collection<int, OauthClient> $clients
 */
class OauthApp extends Model
{
    public const APPROVED = 'approved';

    public const PENDING = 'pending';

    public const REVOKED = 'revoked';

    protected $fillable = [
        'key',
        'name',
        'website',
        'redirect',
        'status',
        'builtin',
        'scopes',
        'user_id',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'builtin' => 'boolean',
            'people' => 'integer',
            'people_at' => 'datetime',
            'last_used_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<OauthClient, $this>
     */
    public function clients(): HasMany
    {
        return $this->hasMany(OauthClient::class, 'app_id');
    }
}
