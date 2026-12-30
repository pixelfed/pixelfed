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

/**
 * Crowdin language ids used as mapping keys in crowdin.yml, with the
 * %locale% value Crowdin would otherwise write. Taken from
 * https://api.crowdin.com/api/v2/languages.
 */
const CROWDIN_LANGUAGES = [
    'bo-BT' => ['locale' => 'bo-BT', 'name' => 'Tibetan'],
    'en-PT' => ['locale' => 'en-PT', 'name' => 'Pirate English'],
    'eo' => ['locale' => 'eo-UY', 'name' => 'Esperanto'],
    'la-LA' => ['locale' => 'la-LA', 'name' => 'Latin'],
    'me' => ['locale' => 'me-ME', 'name' => 'Montenegrin (Latin)'],
    'no' => ['locale' => 'no-NO', 'name' => 'Norwegian'],
    'sr' => ['locale' => 'sr-SP', 'name' => 'Serbian (Cyrillic)'],
    'sr-CS' => ['locale' => 'sr-CS', 'name' => 'Serbian (Latin)'],
    'tlh-AA' => ['locale' => 'tlh-AA', 'name' => 'Klingon'],
];

function crowdinMapping(): array
{
    $yaml = file_get_contents(base_path('crowdin.yml'));
    preg_match('/locale:\n((?:\s{8}.+\n)+)/', $yaml, $block);
    preg_match_all("/^\s+'?([\w-]+)'?:\s*([\w-]+)\s*$/m", $block[1], $pairs, PREG_SET_ORDER);

    $map = [];
    foreach ($pairs as [, $crowdin, $folder]) {
        $map[$crowdin] = $folder;
    }

    return $map;
}

/**
 * Every non-empty string in a lang folder, flattened.
 *
 * @return array<int, string>
 */
function localeStrings(string $locale): array
{
    $strings = [];
    foreach (glob(lang_path($locale.'/*.php')) as $file) {
        $lines = require $file;
        array_walk_recursive($lines, function ($value) use (&$strings) {
            if (is_string($value) && trim($value) !== '') {
                $strings[] = $value;
            }
        });
    }

    return $strings;
}

function letterCount(string $text, string $script): int
{
    return preg_match_all('/\p{'.$script.'}/u', preg_replace('/:\w+|<[^>]+>|https?:\S+/', '', $text));
}

describe('crowdin mapping', function () {
    it('only uses known Crowdin language ids as keys', function () {
        expect(array_diff(array_keys(crowdinMapping()), array_keys(CROWDIN_LANGUAGES)))->toBe([]);
    });

    it('maps every Crowdin placeholder locale we have a folder for', function () {
        $map = crowdinMapping();

        // Serbian folders were renamed by the script of their content, which is
        // the opposite of Crowdin's labels; the Serbian test below covers them.
        foreach (array_diff_key(PLACEHOLDER_LOCALES, ['sr-CS' => 1, 'sr-SP' => 1]) as $old => $new) {
            $crowdin = collect(CROWDIN_LANGUAGES)->search(fn ($language) => $language['locale'] === $old);

            expect($crowdin)->not->toBeFalse($old)
                ->and($map[$crowdin] ?? null)->toBe($new, "{$crowdin} ({$old})");
        }
    });

    it('maps the Serbian languages by script', function () {
        $map = crowdinMapping();

        expect(CROWDIN_LANGUAGES['sr']['name'])->toBe('Serbian (Cyrillic)')
            ->and($map['sr'])->toBe('sr-Cyrl')
            ->and(CROWDIN_LANGUAGES['sr-CS']['name'])->toBe('Serbian (Latin)')
            ->and($map['sr-CS'])->toBe('sr-Latn');
    });

    it('never maps two Crowdin languages to the same folder', function () {
        $folders = array_values(crowdinMapping());

        expect($folders)->toBe(array_values(array_unique($folders)));
    });

    it('uses the same mapping for every file', function () {
        $yaml = file_get_contents(base_path('crowdin.yml'));

        expect(substr_count($yaml, '&locale_mapping'))->toBe(1)
            ->and(preg_match_all('/^\s+languages_mapping:/m', $yaml))
            ->toBe(preg_match_all('/^  - source:/m', $yaml));
    });
});

describe('locale tags', function () {
    it('are valid BCP 47 tags built from ISO codes', function () {
        $languages = [];
        foreach (ResourceBundle::create('en', 'ICUDATA-lang')['Languages'] as $code => $name) {
            $languages[$code] = true;
        }
        $scripts = [];
        foreach (ResourceBundle::create('en', 'ICUDATA-lang')['Scripts'] as $code => $name) {
            $scripts[$code] = true;
        }
        // ISO 639-3 codes that ICU has no display name for yet.
        $languages['cnr'] = true;

        $regions = [];
        foreach (ResourceBundle::create('en', 'ICUDATA-region')['Countries'] as $code => $name) {
            $regions[$code] = true;
        }

        $invalid = [];
        foreach (manifestCodes() as $code) {
            [$tag] = explode('-x-', $code);
            $parts = explode('-', $tag);

            if (! preg_match('/^[a-z]{2,3}(-[A-Z][a-z]{3})?(-[A-Z]{2})?$/', $tag) || ! isset($languages[$parts[0]])) {
                $invalid[] = $code;

                continue;
            }

            foreach (array_slice($parts, 1) as $part) {
                if (! (strlen($part) === 4 ? isset($scripts[$part]) : isset($regions[$part]))) {
                    $invalid[] = $code;
                }
            }
        }

        expect($invalid)->toBe([]);
    });

    it('drop the region where it carries no meaning', function () {
        expect(manifestCodes())->toContain('eo', 'la', 'bo', 'cnr')
            ->not->toContain('eo-UY', 'la-LA', 'bo-BT', 'me-ME');
    });
});

describe('Serbian translations', function () {
    it('keep Latin text out of sr-Cyrl', function () {
        $latin = array_filter(localeStrings('sr-Cyrl'), fn ($s) => letterCount($s, 'Latin') > letterCount($s, 'Cyrillic'));

        expect(array_values($latin))->toBe([]);
    });

    it('keep Cyrillic text out of sr-Latn', function () {
        $cyrillic = array_filter(localeStrings('sr-Latn'), fn ($s) => letterCount($s, 'Cyrillic') > letterCount($s, 'Latin'));

        expect(array_values($cyrillic))->toBe([]);
    });

    it('have Latin translations to serve', function () {
        expect(count(localeStrings('sr-Latn')))->toBeGreaterThan(0);
    });
});

describe('legacy codes at runtime', function () {
    it('normalize regardless of case and separator', function () {
        expect(Localization::normalizeLocale('SR-SP'))->toBe('sr-Latn')
            ->and(Localization::normalizeLocale('Me-Me'))->toBe('cnr')
            ->and(Localization::normalizeLocale(' no-no '))->toBe('nb-NO');
    });

    it('leave current codes alone', function () {
        foreach (manifestCodes() as $code) {
            expect(Localization::normalizeLocale($code))->toBe($code, $code);
        }
    });

    it('render the new tag in html lang for an old session locale', function (string $old, string $new) {
        $this->withSession(['locale' => $old])
            ->get('/site/language')
            ->assertOk()
            ->assertSee('<html lang="'.$new.'"', false);
    })->with([
        ['sr-SP', 'sr-Latn'],
        ['me-ME', 'cnr'],
        ['no-NO', 'nb-NO'],
    ]);

    it('switch to a renamed locale through /i/lang', function () {
        $this->get('/i/lang/sr-Latn')->assertRedirect();

        expect(session('locale'))->toBe('sr-Latn');
    });

    it('accept an old code on /i/lang and store the new one', function () {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/i/lang/no-NO')->assertRedirect();

        expect(session('locale'))->toBe('nb-NO')
            ->and($user->fresh()->language)->toBe('nb-NO');
    });
});

it('reverts stored user languages on rollback', function () {
    $migration = require database_path('migrations/2026_12_18_120000_rename_placeholder_user_locales.php');

    $ids = [];
    foreach (PLACEHOLDER_LOCALES as $old => $new) {
        $ids[$old] = User::factory()->create()->id;
        DB::table('users')->where('id', $ids[$old])->update(['language' => $old]);
    }

    $migration->up();
    $migration->down();

    foreach (PLACEHOLDER_LOCALES as $old => $new) {
        expect(DB::table('users')->where('id', $ids[$old])->value('language'))->toBe($old, $old);
    }
});
