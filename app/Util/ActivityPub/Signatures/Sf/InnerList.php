<?php

namespace App\Util\ActivityPub\Signatures\Sf;

final readonly class InnerList
{
    public function __construct(
        public array $items,
        public array $parameters = [],
    ) {}

    public function parameter(string $name): mixed
    {
        return $this->parameters[$name] ?? null;
    }
}
