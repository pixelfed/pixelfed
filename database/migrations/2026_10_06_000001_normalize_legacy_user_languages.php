<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Inlined so this migration keeps working for instances upgrading from
     * older releases, independent of application locale code.
     *
     * @var array<string, string>
     */
    private const LEGACY_LOCALE_MAP = [
        'af' => 'af-ZA',
        'ar' => 'ar-SA',
        'bn' => 'bn-BD',
        'bs' => 'bs-BA',
        'ca' => 'ca-ES',
        'cs' => 'cs-CZ',
        'cy' => 'cy-GB',
        'da' => 'da-DK',
        'de' => 'de-DE',
        'el' => 'el-GR',
        'en' => 'en-US',
        'eo' => 'eo-UY',
        'es' => 'es-ES',
        'eu' => 'eu-ES',
        'fa' => 'fa-IR',
        'fi' => 'fi-FI',
        'fr' => 'fr-FR',
        'gd' => 'gd-GB',
        'gl' => 'gl-ES',
        'he' => 'he-IL',
        'hi' => 'hi-IN',
        'hr' => 'hr-HR',
        'hu' => 'hu-HU',
        'id' => 'id-ID',
        'it' => 'it-IT',
        'ja' => 'ja-JP',
        'ko' => 'ko-KR',
        'me' => 'me-ME',
        'mk' => 'mk-MK',
        'ms' => 'ms-MY',
        'nl' => 'nl-NL',
        'no' => 'no-NO',
        'oc' => 'oc-FR',
        'pl' => 'pl-PL',
        'pt' => 'pt-PT',
        'ro' => 'ro-RO',
        'ru' => 'ru-RU',
        'sk' => 'sk-SK',
        'sr' => 'sr-CS',
        'sv' => 'sv-SE',
        'th' => 'th-TH',
        'tr' => 'tr-TR',
        'uk' => 'uk-UA',
        'vi' => 'vi-VN',
        'zh-cn' => 'zh-CN',
        'zh-tw' => 'zh-TW',
    ];

    /**
     * Rewrite legacy short language codes stored on users (es, fr, de, ...)
     * to their current locale-coded equivalents (es-ES, fr-FR, de-DE, ...).
     *
     * The lang/ directories and the Vue i18n message bundles were renamed to
     * regional codes, so a user still holding a short code falls back to
     * English and cannot match the language picker. Each legacy value is
     * updated in place; rows already using a regional code are left untouched.
     */
    public function up(): void
    {
        foreach (self::LEGACY_LOCALE_MAP as $legacy => $current) {
            DB::table('users')
                ->where('language', $legacy)
                ->update(['language' => $current]);
        }
    }
};
