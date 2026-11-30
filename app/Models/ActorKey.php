<?php

namespace App\Models;

use App\Util\ActivityPub\Signatures\SignatureAlgorithm;
use App\Util\ActivityPub\Signatures\SigningKey;
use App\Util\ActivityPub\Signatures\VerificationKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActorKey extends Model
{
    protected $guarded = [];

    protected $hidden = ['private_key'];

    protected function casts(): array
    {
        return [
            'instance_actor' => 'boolean',
            'revoked_at' => 'datetime',
        ];
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class);
    }

    public function signatureAlgorithm(): ?SignatureAlgorithm
    {
        return SignatureAlgorithm::tryFrom((string) $this->algorithm);
    }

    public function isLocal(): bool
    {
        return ! empty($this->private_key);
    }

    public function isActive(): bool
    {
        return $this->revoked_at === null;
    }

    public function signingKey(): ?SigningKey
    {
        $algorithm = $this->signatureAlgorithm();

        if (! $algorithm || ! $this->isLocal() || ! $this->isActive()) {
            return null;
        }

        return new SigningKey((string) $this->key_id, (string) $this->private_key, $algorithm);
    }

    public function verificationKey(): ?VerificationKey
    {
        $algorithm = $this->signatureAlgorithm();

        if (! $algorithm || ! $this->isActive() || empty($this->public_key)) {
            return null;
        }

        return new VerificationKey((string) $this->key_id, (string) $this->public_key, $algorithm);
    }
}
