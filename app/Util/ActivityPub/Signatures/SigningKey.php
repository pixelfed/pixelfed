<?php

namespace App\Util\ActivityPub\Signatures;

final readonly class SigningKey
{
    public function __construct(
        public string $keyId,
        public string $privateKey,
        public SignatureAlgorithm $algorithm = SignatureAlgorithm::RsaV15Sha256,
    ) {}

    public function sign(string $message): string
    {
        return $this->algorithm->sign($message, $this->privateKey);
    }
}
