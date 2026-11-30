<?php

namespace App\Util\ActivityPub\Signatures;

enum SignatureFormat: string
{
    case Cavage = 'cavage';
    case Rfc9421 = 'rfc9421';

    public function other(): self
    {
        return $this === self::Cavage ? self::Rfc9421 : self::Cavage;
    }

    public static function fromConfig(mixed $value, self $default = self::Cavage): self
    {
        if ($value instanceof self) {
            return $value;
        }

        if (! is_string($value)) {
            return $default;
        }

        return match (strtolower(trim($value))) {
            'cavage', 'draft-cavage', 'draft' => self::Cavage,
            'rfc9421', 'rfc-9421', '9421', 'http-message-signatures' => self::Rfc9421,
            default => $default,
        };
    }
}
