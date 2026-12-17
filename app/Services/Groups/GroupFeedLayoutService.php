<?php

namespace App\Services\Groups;

use App\Models\UserSetting;

class GroupFeedLayoutService
{
    public const string SETTING = 'groups_feed_layout';

    public const string DEFAULT = 'column';

    public const array LAYOUTS = ['column', 'sidebar', 'compact', 'cards'];

    public static function get(int $userId): string
    {
        $other = UserSetting::query()->where('user_id', $userId)->value('other');
        $other = is_string($other) ? json_decode($other, true) : $other;
        $value = is_array($other) ? ($other[self::SETTING] ?? null) : null;

        return in_array($value, self::LAYOUTS, true) ? $value : self::DEFAULT;
    }

    public static function set(int $userId, string $layout): string
    {
        $layout = in_array($layout, self::LAYOUTS, true) ? $layout : self::DEFAULT;
        $settings = UserSetting::query()->firstOrCreate(['user_id' => $userId]);
        $other = is_array($settings->other) ? $settings->other : [];
        $other[self::SETTING] = $layout;
        $settings->other = $other;
        $settings->save();

        return $layout;
    }
}
