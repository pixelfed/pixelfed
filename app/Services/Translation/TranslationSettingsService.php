<?php

namespace App\Services\Translation;

use App\Models\User;
use App\Models\UserSetting;
use App\Services\PostLanguageService;

class TranslationSettingsService
{
    public const AUTO = ['nowhere', 'captions', 'everywhere'];

    public const MAX_LANGUAGES = 20;

    public static function interfaceLanguage(User $user): string
    {
        return PostLanguageService::fromLocale($user->language) ?? 'en';
    }

    /**
     * @return array{languages: list<string>, auto: string}
     */
    public static function get(User $user): array
    {
        $other = UserSetting::query()->where('user_id', $user->id)->value('other');
        $other = is_string($other) ? json_decode($other, true) : $other;
        $saved = is_array($other) && is_array($other['translation'] ?? null) ? $other['translation'] : null;
        $interface = self::interfaceLanguage($user);

        if ($saved === null) {
            $posting = PostLanguageService::preferred($user);

            return [
                'languages' => $posting && $posting !== $interface ? [$posting] : [],
                'auto' => 'nowhere',
            ];
        }

        return [
            'languages' => self::clean($saved['languages'] ?? [], $interface),
            'auto' => in_array($saved['auto'] ?? null, self::AUTO, true) ? $saved['auto'] : 'nowhere',
        ];
    }

    /**
     * @param  array{languages?: mixed, auto?: mixed}  $input
     * @return array{languages: list<string>, auto: string}
     */
    public static function save(User $user, array $input): array
    {
        $current = self::get($user);
        $next = [
            'languages' => array_key_exists('languages', $input) ? self::clean($input['languages'], self::interfaceLanguage($user)) : $current['languages'],
            'auto' => in_array($input['auto'] ?? null, self::AUTO, true) ? $input['auto'] : $current['auto'],
        ];

        $settings = UserSetting::query()->firstOrCreate(['user_id' => $user->id]);
        $other = is_array($settings->other) ? $settings->other : [];
        $other['translation'] = $next;
        $settings->other = $other;
        $settings->save();

        return $next;
    }

    /**
     * @return list<string>
     */
    protected static function clean(mixed $languages, string $interface): array
    {
        $out = [];

        foreach (is_array($languages) ? $languages : [] as $language) {
            $code = PostLanguageService::normalize($language);

            if ($code !== null && $code !== $interface && ! in_array($code, $out, true)) {
                $out[] = $code;
            }
        }

        return array_slice($out, 0, self::MAX_LANGUAGES);
    }
}
