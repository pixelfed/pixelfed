<?php

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(LazilyRefreshDatabase::class);

function localeManifest(): array
{
    return json_decode(file_get_contents(lang_path('locales.json')), true, 512, JSON_THROW_ON_ERROR);
}

function icuKeys(string $bundle, string $key): array
{
    $data = ResourceBundle::create('en', $bundle);
    $keys = [];
    foreach ($data[$key] as $code => $name) {
        $keys[$code] = true;
    }

    return $keys;
}

describe('locales.json', function () {
    it('contains only real locales', function () {
        $scripts = icuKeys('ICUDATA-lang', 'Scripts');
        $regions = icuKeys('ICUDATA-region', 'Countries');

        $invalid = [];
        foreach (localeManifest() as $entry) {
            $code = $entry['code'];
            $parts = explode('-', $code);

            if (! preg_match('/^[a-z]{2,3}(-[A-Z][a-z]{3})?(-[A-Z]{2})?$/', $code)
                || Locale::getDisplayLanguage($parts[0], 'en') === $parts[0]
            ) {
                $invalid[] = $code;

                continue;
            }

            foreach (array_slice($parts, 1) as $part) {
                $known = strlen($part) === 4 ? isset($scripts[$part]) : isset($regions[$part]);
                if (! $known) {
                    $invalid[] = $code;
                }
            }
        }

        expect($invalid)->toBe([]);
    });

    it('has a matching lang folder and a readable label for each entry', function () {
        foreach (localeManifest() as $entry) {
            expect(is_dir(lang_path($entry['code'])))->toBeTrue($entry['code']);
            expect($entry['name'])->not->toBe($entry['code']);
            expect($entry['name'])->not->toMatch('/\([A-Z]{2}\)$/');
        }
    });

    it('does not list removed placeholder or novelty locales', function () {
        $codes = array_column(localeManifest(), 'code');

        expect(array_intersect($codes, [
            'la-LA', 'me-ME', 'sr-SP', 'sr-CS', 'eo-UY', 'bo-BT', 'no-NO',
            'syc-SY', 'en-x-pirate', 'en-PT', 'tlh', 'tlh-AA',
        ]))->toBe([]);
    });
});

describe('rename_invalid_user_locales migration', function () {
    it('rewrites placeholder locales and clears removed ones', function () {
        $migration = require database_path('migrations/2026_12_16_070000_rename_invalid_user_locales.php');

        $expected = [
            'la-LA' => 'la',
            'me-ME' => 'cnr',
            'sr-SP' => 'sr-Latn',
            'sr-CS' => 'sr-Cyrl',
            'eo-UY' => 'eo',
            'bo-BT' => 'bo',
            'no-NO' => 'nb-NO',
            'syc-SY' => null,
            'en-x-pirate' => null,
            'tlh-AA' => null,
            'fr-FR' => 'fr-FR',
        ];

        $ids = [];
        foreach (array_keys($expected) as $language) {
            $ids[$language] = User::factory()->create()->id;
            DB::table('users')->where('id', $ids[$language])->update(['language' => $language]);
        }
        $unset = User::factory()->create()->id;
        DB::table('users')->where('id', $unset)->update(['language' => null]);

        $migration->up();
        $migration->up();

        foreach ($expected as $before => $after) {
            expect(DB::table('users')->where('id', $ids[$before])->value('language'))->toBe($after, $before);
        }
        expect(DB::table('users')->where('id', $unset)->value('language'))->toBeNull();
    });
});
