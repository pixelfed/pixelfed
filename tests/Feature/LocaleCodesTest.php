<?php

use App\Models\User;
use App\Util\Localization\Localization;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(LazilyRefreshDatabase::class);

const PLACEHOLDER_LOCALES = [
    'bo-BT' => 'bo',
    'eo-UY' => 'eo',
    'la-LA' => 'la',
    'me-ME' => 'cnr',
    'no-NO' => 'nb-NO',
    'sr-CS' => 'sr-Cyrl',
    'sr-SP' => 'sr-Latn',
];

function manifestCodes(): array
{
    $manifest = json_decode(file_get_contents(lang_path('locales.json')), true, 512, JSON_THROW_ON_ERROR);

    return array_column($manifest, 'code');
}

it('lists no placeholder locale codes', function () {
    expect(array_intersect(manifestCodes(), array_keys(PLACEHOLDER_LOCALES)))->toBe([]);
});

it('has a lang folder and web app messages for every renamed code', function () {
    foreach (PLACEHOLDER_LOCALES as $old => $new) {
        expect(manifestCodes())->toContain($new);
        expect(is_dir(lang_path($new)))->toBeTrue($new);
        expect(is_dir(lang_path($old)))->toBeFalse($old);
        expect(is_file(resource_path("js/i18n/locales/{$new}.json")))->toBeTrue($new);
        expect(is_file(resource_path("js/i18n/locales/{$old}.json")))->toBeFalse($old);
    }
});

it('gives every manifest entry a readable name', function () {
    $manifest = json_decode(file_get_contents(lang_path('locales.json')), true, 512, JSON_THROW_ON_ERROR);

    foreach ($manifest as $entry) {
        expect($entry['name'])->not->toBe($entry['code'], $entry['code'])
            ->and($entry['name'])->not->toMatch('/\([A-Z]{2}\)$/', $entry['code']);
    }
});

it('maps old placeholder codes in sessions and settings to the new ones', function () {
    foreach (PLACEHOLDER_LOCALES as $old => $new) {
        expect(Localization::normalizeLocale($old))->toBe($new, $old);
    }

    expect(Localization::normalizeLocale('no'))->toBe('nb-NO')
        ->and(Localization::normalizeLocale('me'))->toBe('cnr')
        ->and(Localization::normalizeLocale('eo'))->toBe('eo');
});

it('maps every crowdin language to an existing lang folder', function () {
    $yaml = file_get_contents(base_path('crowdin.yml'));
    preg_match('/locale:\n((?:\s{8}.+\n)+)/', $yaml, $block);

    preg_match_all("/^\s+'?([\w-]+)'?:\s*([\w-]+)\s*$/m", $block[1], $pairs, PREG_SET_ORDER);
    expect($pairs)->not->toBeEmpty();

    foreach ($pairs as [, $crowdin, $folder]) {
        if (in_array($folder, ['tlh'], true)) {
            continue;
        }
        expect(is_dir(lang_path($folder)))->toBeTrue("{$crowdin} -> {$folder}");
    }
});

it('rewrites stored user languages with placeholder codes', function () {
    $migration = require database_path('migrations/2026_12_18_120000_rename_placeholder_user_locales.php');

    $cases = PLACEHOLDER_LOCALES + ['fr-FR' => 'fr-FR'];
    $ids = [];
    foreach (array_keys($cases) as $language) {
        $ids[$language] = User::factory()->create()->id;
        DB::table('users')->where('id', $ids[$language])->update(['language' => $language]);
    }

    $migration->up();
    $migration->up();

    foreach ($cases as $before => $after) {
        expect(DB::table('users')->where('id', $ids[$before])->value('language'))->toBe($after, $before);
    }
});
