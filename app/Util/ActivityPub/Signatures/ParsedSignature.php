<?php

namespace App\Util\ActivityPub\Signatures;

use App\Util\ActivityPub\Signatures\Sf\InnerList;

final readonly class ParsedSignature
{
    public function __construct(
        public SignatureFormat $format,
        public string $keyId,
        public array $covered,
        public ?string $algorithm,
        public string $signature,
        public array $parameters = [],
        public ?string $label = null,
        public ?InnerList $input = null,
    ) {}

    public function covers(string $component): bool
    {
        return in_array(strtolower($component), $this->covered, true);
    }

    public function coversAll(array $components): bool
    {
        foreach ($components as $component) {
            if (! $this->covers($component)) {
                return false;
            }
        }

        return true;
    }

    public function isRfc9421(): bool
    {
        return $this->format === SignatureFormat::Rfc9421;
    }

    public function created(): ?int
    {
        $created = $this->parameters['created'] ?? null;

        if (is_int($created)) {
            return $created;
        }

        if (is_string($created) && ctype_digit($created)) {
            return (int) $created;
        }

        return null;
    }

    public function expires(): ?int
    {
        $expires = $this->parameters['expires'] ?? null;

        if (is_int($expires)) {
            return $expires;
        }

        if (is_string($expires) && ctype_digit($expires)) {
            return (int) $expires;
        }

        return null;
    }
}
