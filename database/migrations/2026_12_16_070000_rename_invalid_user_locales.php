<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Inlined so this migration keeps working independent of application
     * locale code. A null value clears the stored language so the instance
     * default applies.
     *
     * @var array<string, string|null>
     */
    private const LOCALE_RENAMES = [
        'la-LA' => 'la',
        'me-ME' => 'cnr',
        'sr-SP' => 'sr-Latn',
        'sr-CS' => 'sr-Cyrl',
        'eo-UY' => 'eo',
        'bo-BT' => 'bo',
        'no-NO' => 'nb-NO',
        'syc-SY' => null,
        'en-x-pirate' => null,
        'en-PT' => null,
        'tlh-AA' => null,
        'tlh' => null,
    ];

    /**
     * Rewrite stored user languages that used placeholder or removed locale
     * codes. Rows already holding a current code are left untouched, so the
     * migration can safely run more than once.
     */
    public function up(): void
    {
        DB::table('users')
            ->whereIn('language', array_keys(self::LOCALE_RENAMES))
            ->select('id', 'language')
            ->chunkById(1000, function ($users) {
                foreach ($users as $user) {
                    DB::table('users')
                        ->where('id', $user->id)
                        ->update(['language' => self::LOCALE_RENAMES[$user->language]]);
                }
            });
    }
};
