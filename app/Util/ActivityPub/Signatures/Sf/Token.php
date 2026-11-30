<?php

namespace App\Util\ActivityPub\Signatures\Sf;

final readonly class Token
{
    public function __construct(public string $value) {}
}
