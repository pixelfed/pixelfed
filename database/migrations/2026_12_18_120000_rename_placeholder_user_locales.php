<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Inlined so this migration keeps working if the application locale
     * map changes later.
     *
     * @var array<string, string>
     */
    private const LOCALE_RENAMES = [
        'bo-BT' => 'bo',
        'eo-UY' => 'eo',
        'la-LA' => 'la',
        'me-ME' => 'cnr',
        'no-NO' => 'nb-NO',
        'sr-CS' => 'sr-Cyrl',
        'sr-SP' => 'sr-Latn',
    ];

    /**
     * Rewrite stored user languages that used placeholder locale codes.
     * Rows already holding a current code are left alone, so this is safe
     * to run more than once.
     */
    public function up(): void
    {
        foreach (self::LOCALE_RENAMES as $from => $to) {
            DB::table('users')->where('language', $from)->update(['language' => $to]);
        }
    }

    public function down(): void
    {
        foreach (self::LOCALE_RENAMES as $from => $to) {
            DB::table('users')->where('language', $to)->update(['language' => $from]);
        }
    }
};
