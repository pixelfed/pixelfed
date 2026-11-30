<?php

namespace App\Util\ActivityPub\Signatures;

use App\Util\ActivityPub\Signatures\Sf\ByteSequence;
use App\Util\ActivityPub\Signatures\Sf\Item;
use App\Util\ActivityPub\Signatures\Sf\Parser;
use App\Util\ActivityPub\Signatures\Sf\Serializer;
use Throwable;

final class ContentDigest
{
    private const array ALGORITHMS = [
        'sha-256' => 'sha256',
        'sha-512' => 'sha512',
    ];

    public static function header(string $body): string
    {
        return self::fromSha256(base64_encode(hash('sha256', $body, true)));
    }

    public static function fromSha256(string $base64Digest): string
    {
        $raw = base64_decode($base64Digest, true);

        if ($raw === false || strlen($raw) !== 32) {
            throw new SignatureException('Invalid SHA-256 digest.');
        }

        return Serializer::dictionary(['sha-256' => new Item(new ByteSequence($raw))]);
    }

    public static function verify(?string $header, string $body): bool
    {
        if ($header === null || trim($header) === '') {
            return false;
        }

        try {
            $members = Parser::dictionary($header);
        } catch (Throwable) {
            return false;
        }

        $checked = 0;

        foreach ($members as $name => $member) {
            if (! isset(self::ALGORITHMS[$name])) {
                continue;
            }

            if (! $member instanceof Item || ! $member->value instanceof ByteSequence) {
                return false;
            }

            if (! hash_equals(hash(self::ALGORITHMS[$name], $body, true), $member->value->value)) {
                return false;
            }

            $checked++;
        }

        return $checked > 0;
    }
}
