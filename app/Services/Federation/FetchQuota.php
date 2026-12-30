<?php

namespace App\Services\Federation;

use Illuminate\Support\Facades\RateLimiter;

class FetchQuota
{
    private const HOUR = 3600;

    private const DAY = 86400;

    public static function take(string $key, int $hourly, int $daily): ?int
    {
        $windows = array_values(array_filter([
            [$key.':hour', $hourly, self::HOUR],
            [$key.':day', $daily, self::DAY],
        ], fn (array $window) => $window[1] > 0));

        foreach ($windows as [$name, $max]) {
            if (RateLimiter::tooManyAttempts($name, $max)) {
                return max(1, RateLimiter::availableIn($name));
            }
        }

        foreach ($windows as [$name, , $decay]) {
            RateLimiter::increment($name, $decay);
        }

        return null;
    }
}
