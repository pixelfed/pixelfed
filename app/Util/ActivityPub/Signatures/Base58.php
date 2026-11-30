<?php

namespace App\Util\ActivityPub\Signatures;

use InvalidArgumentException;

final class Base58
{
    private const string ALPHABET = '123456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';

    private const int CHUNK_DIGITS = 5;

    private const int CHUNK_BASE = 656356768;

    public static function encode(string $bytes): string
    {
        $length = strlen($bytes);
        $zeros = 0;

        while ($zeros < $length && $bytes[$zeros] === "\x00") {
            $zeros++;
        }

        $limbs = [];

        for ($i = $zeros; $i < $length; $i++) {
            $carry = ord($bytes[$i]);

            foreach ($limbs as $index => $limb) {
                $value = $limb * 256 + $carry;
                $limbs[$index] = $value % self::CHUNK_BASE;
                $carry = intdiv($value, self::CHUNK_BASE);
            }

            while ($carry > 0) {
                $limbs[] = $carry % self::CHUNK_BASE;
                $carry = intdiv($carry, self::CHUNK_BASE);
            }
        }

        $out = '';
        $last = count($limbs) - 1;

        for ($index = $last; $index >= 0; $index--) {
            $limb = $limbs[$index];
            $digits = '';

            for ($d = 0; $d < self::CHUNK_DIGITS; $d++) {
                $digits = self::ALPHABET[$limb % 58].$digits;
                $limb = intdiv($limb, 58);

                if ($index === $last && $limb === 0) {
                    break;
                }
            }

            $out .= $digits;
        }

        return str_repeat('1', $zeros).$out;
    }

    public static function decode(string $encoded): string
    {
        $length = strlen($encoded);
        $zeros = 0;

        while ($zeros < $length && $encoded[$zeros] === '1') {
            $zeros++;
        }

        $limbs = [];

        for ($i = $zeros; $i < $length; $i++) {
            $digit = strpos(self::ALPHABET, $encoded[$i]);

            if ($digit === false) {
                throw new InvalidArgumentException('Invalid base58 character.');
            }

            $carry = $digit;

            foreach ($limbs as $index => $limb) {
                $value = $limb * 58 + $carry;
                $limbs[$index] = $value & 0xFFFFFF;
                $carry = $value >> 24;
            }

            while ($carry > 0) {
                $limbs[] = $carry & 0xFFFFFF;
                $carry >>= 24;
            }
        }

        $out = '';

        for ($index = count($limbs) - 1; $index >= 0; $index--) {
            $out .= chr(($limbs[$index] >> 16) & 0xFF).chr(($limbs[$index] >> 8) & 0xFF).chr($limbs[$index] & 0xFF);
        }

        return str_repeat("\x00", $zeros).ltrim($out, "\x00");
    }
}
