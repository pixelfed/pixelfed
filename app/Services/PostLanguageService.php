<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserSetting;

class PostLanguageService
{
    public const SETTING = 'default_language';

    public const INPUT_RULE = 'sometimes|nullable|string|max:35';

    protected const LEGACY = ['iw' => 'he', 'in' => 'id', 'ji' => 'yi', 'jw' => 'jv', 'mo' => 'ro'];

    protected const UNKNOWN = ['und', 'mul', 'mis', 'zxx'];

    protected const PATTERN = '/^([a-z]{2,3})(?:-([a-z]{4}|[a-z]{2}|[0-9]{3}))?(?:-[a-z0-9]{1,8})*$/i';

    public static function normalize(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = str_replace('_', '-', trim($value));

        if ($value === '' || strlen($value) > 35 || ! preg_match(self::PATTERN, $value, $match)) {
            return null;
        }

        $primary = strtolower($match[1]);
        $primary = self::LEGACY[$primary] ?? $primary;

        if (in_array($primary, self::UNKNOWN, true)) {
            return null;
        }

        $sub = $match[2] ?? '';

        if ($sub === '') {
            return $primary;
        }

        return $primary.'-'.(strlen($sub) === 4 ? ucfirst(strtolower($sub)) : strtoupper($sub));
    }

    public static function fromLocale(?string $locale): ?string
    {
        $code = self::normalize($locale);

        if ($code === null) {
            return null;
        }

        [$primary, $sub] = array_pad(explode('-', $code, 2), 2, '');

        if ($primary === 'zh') {
            return match ($sub) {
                'TW', 'Hant' => 'zh-TW',
                'HK', 'MO' => 'zh-HK',
                default => 'zh',
            };
        }

        return $primary === 'me' ? 'cnr' : $primary;
    }

    /**
     * @param  array<mixed>  $object
     */
    public static function fromObject(array $object): ?string
    {
        $map = $object['contentMap'] ?? null;

        if (! is_array($map)) {
            $tag = $object['language'] ?? null;

            return is_array($tag) ? self::normalize($tag['identifier'] ?? null) : null;
        }

        $content = $object['content'] ?? null;
        $first = null;

        foreach ($map as $key => $value) {
            $code = is_string($key) ? self::normalize($key) : null;

            if ($code === null) {
                continue;
            }

            if (is_string($content) && $value === $content) {
                return $code;
            }

            $first ??= $code;
        }

        return $first;
    }

    /**
     * @return array{contentMap?: array<string, string>}
     */
    public static function contentMap(?string $language, mixed $content): array
    {
        $code = self::normalize($language);

        return $code !== null && is_string($content) ? ['contentMap' => [$code => $content]] : [];
    }

    public static function preferred(User|int|string|null $user): ?string
    {
        $id = $user instanceof User ? $user->id : $user;

        if (! $id) {
            return null;
        }

        $compose = UserSetting::query()->where('user_id', $id)->value('compose_settings');
        $compose = is_string($compose) ? json_decode($compose, true) : $compose;

        return is_array($compose) ? self::normalize($compose[self::SETTING] ?? null) : null;
    }

    public static function defaultFor(User $user): string
    {
        return self::preferred($user) ?? self::fromLocale($user->language) ?? 'en';
    }

    public static function forInput(mixed $input, User|int|string|null $user): ?string
    {
        return self::normalize($input) ?? self::preferred($user);
    }
}
