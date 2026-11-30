<?php

namespace App\Util\ActivityPub\Signatures;

use InvalidArgumentException;

final class Der
{
    public const int INTEGER = 0x02;

    public const int BIT_STRING = 0x03;

    public const int OCTET_STRING = 0x04;

    public const int NULL = 0x05;

    public const int OID = 0x06;

    public const int SEQUENCE = 0x30;

    public static function encode(int $tag, string $value): string
    {
        return chr($tag).self::length(strlen($value)).$value;
    }

    public static function sequence(string $value): string
    {
        return self::encode(self::SEQUENCE, $value);
    }

    public static function oid(string $hex): string
    {
        return self::encode(self::OID, (string) hex2bin($hex));
    }

    public static function null(): string
    {
        return chr(self::NULL).chr(0);
    }

    public static function bitString(string $value): string
    {
        return self::encode(self::BIT_STRING, chr(0).$value);
    }

    public static function integer(string $bytes): string
    {
        $bytes = ltrim($bytes, "\x00");

        if ($bytes === '' || (ord($bytes[0]) & 0x80) !== 0) {
            $bytes = "\x00".$bytes;
        }

        return self::encode(self::INTEGER, $bytes);
    }

    public static function read(string $data, int &$offset): array
    {
        $size = strlen($data);

        if ($offset + 2 > $size) {
            throw new InvalidArgumentException('Truncated DER element.');
        }

        $tag = ord($data[$offset++]);
        $length = ord($data[$offset++]);

        if ($length & 0x80) {
            $count = $length & 0x7F;

            if ($count === 0 || $count > 4 || $offset + $count > $size) {
                throw new InvalidArgumentException('Invalid DER length.');
            }

            $length = 0;

            for ($i = 0; $i < $count; $i++) {
                $length = ($length << 8) | ord($data[$offset++]);
            }
        }

        if ($offset + $length > $size) {
            throw new InvalidArgumentException('Truncated DER value.');
        }

        $value = substr($data, $offset, $length);
        $offset += $length;

        return [$tag, $value];
    }

    public static function children(string $value): array
    {
        $offset = 0;
        $children = [];
        $size = strlen($value);

        while ($offset < $size) {
            $children[] = self::read($value, $offset);
        }

        return $children;
    }

    public static function single(string $data): array
    {
        $offset = 0;
        $element = self::read($data, $offset);

        if ($offset !== strlen($data)) {
            throw new InvalidArgumentException('Trailing data after DER element.');
        }

        return $element;
    }

    private static function length(int $length): string
    {
        if ($length < 0x80) {
            return chr($length);
        }

        $bytes = '';

        while ($length > 0) {
            $bytes = chr($length & 0xFF).$bytes;
            $length >>= 8;
        }

        return chr(0x80 | strlen($bytes)).$bytes;
    }
}
