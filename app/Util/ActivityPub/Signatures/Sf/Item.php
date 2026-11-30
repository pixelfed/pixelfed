<?php

namespace App\Util\ActivityPub\Signatures\Sf;

final readonly class Item
{
    public function __construct(
        public int|float|string|bool|Token|ByteSequence $value,
        public array $parameters = [],
    ) {}

    public function parameter(string $name): mixed
    {
        return $this->parameters[$name] ?? null;
    }
}
