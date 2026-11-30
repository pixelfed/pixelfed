<?php

namespace App\Util\ActivityPub\Signatures\Sf;

final readonly class ByteSequence
{
    public function __construct(public string $value) {}
}
