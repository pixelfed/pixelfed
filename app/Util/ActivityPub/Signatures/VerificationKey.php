<?php

namespace App\Util\ActivityPub\Signatures;

final readonly class VerificationKey
{
    public function __construct(
        public string $keyId,
        public string $publicKey,
        public ?SignatureAlgorithm $algorithm = null,
    ) {}

    public function keyType(): ?KeyType
    {
        return KeyMaterial::publicKeyType($this->publicKey);
    }

    public function resolveAlgorithm(?string $declared, array $accepted): ?SignatureAlgorithm
    {
        $type = $this->keyType();

        if ($type === null) {
            return null;
        }

        if ($declared !== null) {
            $algorithm = SignatureAlgorithm::tryFrom($declared);

            if ($algorithm === null) {
                return null;
            }
        } else {
            $algorithm = $this->algorithm ?? SignatureAlgorithm::defaultFor($type);
        }

        if ($algorithm->keyType() !== $type) {
            return null;
        }

        if ($this->algorithm !== null && $this->algorithm !== $algorithm) {
            return null;
        }

        if (! in_array($algorithm, $accepted, true) || ! $algorithm->isSupported()) {
            return null;
        }

        return $algorithm;
    }
}
