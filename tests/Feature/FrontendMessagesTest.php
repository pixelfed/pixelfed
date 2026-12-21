<?php

use App\Util\Localization\FrontendMessages;
use Illuminate\Support\Facades\File;

it('turns Laravel placeholders into vue-i18n ones', function () {
    expect(FrontendMessages::convert('Already follow :username?'))->toBe('Already follow {username}?');
    expect(FrontendMessages::convert('Recently on {name}'))->toBe('Recently on {name}');
    expect(FrontendMessages::convert('<strong>:count filters</strong>'))->toBe('<strong>{count} filters</strong>');
});

it('leaves times, ratios and links alone', function () {
    expect(FrontendMessages::convert('Opens at 10:30 in 4:3 on https://pixelfed.org'))
        ->toBe('Opens at 10:30 in 4:3 on https://pixelfed.org');
});

it('escapes characters vue-i18n reads as syntax', function () {
    expect(FrontendMessages::convert('Email hi@pixelfed.org'))->toBe("Email hi{'@'}pixelfed.org");
    expect(FrontendMessages::convert('Use { and }'))->toBe("Use {'{'} and {'}'}");
});

it('converts Laravel plurals', function () {
    expect(FrontendMessages::convert('apple|apples'))->toBe('apple | apples');
    expect(FrontendMessages::convert('{0} No posts|{1} :count post|[2,*] :count posts'))
        ->toBe('No posts | {count} post | {count} posts');
    expect(FrontendMessages::convert('{0} No posts|:count post|:count posts'))
        ->toBe('No posts | {count} post | {count} posts');
});

it('skips plurals the web app cannot pick between', function () {
    expect(FrontendMessages::convert('{0} none|[1,19] some|[20,*] many'))->toBeNull();
    expect(FrontendMessages::convert('one|'))->toBeNull();
});

it('keeps server only files out of the web app', function () {
    $groups = FrontendMessages::groups('en-US');

    expect($groups)->toContain('web');
    foreach (FrontendMessages::SERVER_ONLY as $group) {
        expect($groups)->not->toContain($group);
    }
});

it('exports en-US without skipping any key', function () {
    $warnings = [];
    FrontendMessages::forLocale('en-US', $warnings);

    expect($warnings)->toBe([]);
});

it('has up to date web app message files for every locale', function () {
    $locales = collect(File::directories(lang_path()))
        ->map(fn (string $dir) => basename($dir))
        ->reject(fn (string $name) => $name === 'vendor')
        ->sort()
        ->values();

    $files = collect(File::glob(resource_path(FrontendMessages::OUTPUT.'/*.json')))
        ->map(fn (string $file) => pathinfo($file, PATHINFO_FILENAME))
        ->sort()
        ->values();

    expect($files->all())->toBe($locales->all(), 'Run php artisan i18n:export --force');

    foreach ($locales as $locale) {
        expect(File::get(FrontendMessages::path($locale)))
            ->toBe(FrontendMessages::encode(FrontendMessages::forLocale($locale)), "Run php artisan i18n:export --force ({$locale} is out of date)");
    }
});
