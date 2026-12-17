<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProfileField extends Model
{
    public const KIND_WEBSITE = 'website';

    public const KIND_FIELD = 'field';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'verified_at' => 'datetime',
            'checked_at' => 'datetime',
        ];
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class);
    }

    public function state(): ?string
    {
        if (! $this->url) {
            return null;
        }

        if ($this->checked_at === null) {
            return 'checking';
        }

        return $this->verified_at ? 'verified' : 'unverified';
    }
}
