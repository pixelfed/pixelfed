<?php

namespace App\Util\ActivityPub\Signatures\Sf;

use InvalidArgumentException;

final class Serializer
{
    public static function dictionary(array $members): string
    {
        $out = [];

        foreach ($members as $key => $member) {
            $key = self::key((string) $key);

            if ($member instanceof Item && $member->value === true) {
                $out[] = $key.self::parameters($member->parameters);

                continue;
            }

            $out[] = $key.'='.self::member($member);
        }

        return implode(', ', $out);
    }

    public static function member(Item|InnerList $member): string
    {
        return $member instanceof InnerList ? self::innerList($member) : self::item($member);
    }

    public static function innerList(InnerList $list): string
    {
        return '('.implode(' ', array_map(self::item(...), $list->items)).')'.self::parameters($list->parameters);
    }

    public static function item(Item $item): string
    {
        return self::bareItem($item->value).self::parameters($item->parameters);
    }

    public static function parameters(array $parameters): string
    {
        $out = '';

        foreach ($parameters as $key => $value) {
            $out .= ';'.self::key((string) $key);

            if ($value !== true) {
                $out .= '='.self::bareItem($value);
            }
        }

        return $out;
    }

    public static function bareItem(mixed $value): string
    {
        return match (true) {
            is_bool($value) => $value ? '?1' : '?0',
            is_int($value) => self::integer($value),
            is_float($value) => self::decimal($value),
            is_string($value) => self::string($value),
            $value instanceof Token => self::token($value),
            $value instanceof ByteSequence => ':'.base64_encode($value->value).':',
            default => throw new InvalidArgumentException('Unsupported structured field value.'),
        };
    }

    public static function string(string $value): string
    {
        if (preg_match('/[^\x20-\x7E]/', $value)) {
            throw new InvalidArgumentException('Structured field strings must be printable ASCII.');
        }

        return '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $value).'"';
    }

    private static function integer(int $value): string
    {
        if (abs($value) > 999999999999999) {
            throw new InvalidArgumentException('Structured field integer out of range.');
        }

        return (string) $value;
    }

    private static function decimal(float $value): string
    {
        $rounded = round($value, 3, PHP_ROUND_HALF_EVEN);

        if (abs($rounded) >= 1000000000000) {
            throw new InvalidArgumentException('Structured field decimal out of range.');
        }

        $out = rtrim(number_format($rounded, 3, '.', ''), '0');

        return str_ends_with($out, '.') ? $out.'0' : $out;
    }

    private static function token(Token $token): string
    {
        if (! preg_match('/^[A-Za-z*][A-Za-z0-9!#$%&\'*+\-.^_`|~:\/]*$/', $token->value)) {
            throw new InvalidArgumentException('Invalid structured field token.');
        }

        return $token->value;
    }

    private static function key(string $key): string
    {
        if (! preg_match('/^[a-z*][a-z0-9_\-.*]*$/', $key)) {
            throw new InvalidArgumentException('Invalid structured field key.');
        }

        return $key;
    }
}
