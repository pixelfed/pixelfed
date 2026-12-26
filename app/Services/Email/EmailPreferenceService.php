<?php

namespace App\Services\Email;

use App\Models\EmailPreference;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\URL;

class EmailPreferenceService
{
    public const string DIGEST = 'digest';

    public const string INACTIVE = 'inactive';

    public const array LISTS = [self::DIGEST, self::INACTIVE];

    public const array COLUMNS = [
        self::DIGEST => 'weekly_digest',
        self::INACTIVE => 'inactive_reminder',
    ];

    public const int DEFAULT_DAILY_LIMIT = 500;

    public const int MAX_DAILY_LIMIT = 1000000;

    private const string QUOTA_KEY = 'pf:emails:sent:';

    public static function enabled(string $list): bool
    {
        return in_array($list, self::LISTS, true) && (bool) config_cache('instance.emails.'.$list.'.enabled');
    }

    public static function for(int $userId): EmailPreference
    {
        return EmailPreference::query()->firstOrNew(['user_id' => $userId]);
    }

    public static function wants(int $userId, string $list): bool
    {
        return (bool) self::for($userId)->{self::COLUMNS[$list]};
    }

    public static function set(int $userId, string $list, bool $on): EmailPreference
    {
        $preference = self::for($userId);
        $column = self::COLUMNS[$list];

        if ($list === self::DIGEST && $on && ! $preference->weekly_digest) {
            $preference->digest_sent_at = Carbon::now();
        }

        $preference->{$column} = $on;
        $preference->save();

        return $preference;
    }

    public static function canReceive(?User $user): bool
    {
        return $user !== null
            && $user->status === null
            && $user->profile_id !== null
            && $user->email_verified_at !== null
            && filled($user->email);
    }

    public static function unsubscribeUrl(int $userId, string $list): string
    {
        return url(URL::signedRoute('email.unsubscribe', ['user' => $userId, 'list' => $list], absolute: false));
    }

    public static function dailyLimit(): int
    {
        $value = config_cache('instance.emails.daily_limit');

        return is_numeric($value) ? max(0, min((int) $value, self::MAX_DAILY_LIMIT)) : self::DEFAULT_DAILY_LIMIT;
    }

    public static function remainingToday(): int
    {
        return max(0, self::dailyLimit() - (int) Cache::get(self::quotaKey(), 0));
    }

    public static function countSent(int $total): void
    {
        Cache::add(self::quotaKey(), 0, Carbon::now()->addDays(2));
        Cache::increment(self::quotaKey(), $total);
    }

    private static function quotaKey(): string
    {
        return self::QUOTA_KEY.Carbon::now()->toDateString();
    }
}
