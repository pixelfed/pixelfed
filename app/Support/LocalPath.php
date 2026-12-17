<?php

namespace App\Support;

class LocalPath
{
    public const MAX_LENGTH = 2000;

    public static function from(mixed $value): ?string
    {
        if (! is_string($value) || $value === '' || strlen($value) > self::MAX_LENGTH) {
            return null;
        }

        if ($value[0] !== '/' || str_starts_with($value, '//')) {
            return null;
        }

        if (str_contains($value, '\\') || preg_match('/[\x00-\x1F\x7F]/', $value)) {
            return null;
        }

        $parts = parse_url($value);

        if ($parts === false || isset($parts['scheme']) || isset($parts['host']) || isset($parts['user'])) {
            return null;
        }

        return $value;
    }
}
