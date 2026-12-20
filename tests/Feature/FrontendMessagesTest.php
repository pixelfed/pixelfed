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
    foreach (['auth', 'pagination', 'passwords', 'validation', 'settings'] as $group) {
        expect($groups)->not->toContain($group);
    }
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

it('only exports the groups the web app reads', function () {
    expect(FrontendMessages::groups('en-US'))->toBe(['helpcenter', 'web', 'webui']);

    $messages = json_decode(File::get(FrontendMessages::path('en-US')), true);

    expect(array_keys($messages))->toBe(['helpcenter', 'web', 'webui']);
});

it('exports every group the web app looks up', function () {
    $used = [];

    foreach (File::allFiles(resource_path('js')) as $file) {
        $path = str_replace('\\', '/', $file->getPathname());

        if (! preg_match('/\.(vue|ts)$/', $path) || str_contains($path, '/__tests__/') || str_contains($path, '/i18n/locales/')) {
            continue;
        }

        preg_match_all('/\bt[em]?\(\s*[\'"`]([a-z]+)\./', $file->getContents(), $calls);
        preg_match_all('/(?<![:\w-])keypath(?:="|:\s*[\'"`])([a-z]+)\./', $file->getContents(), $paths);

        foreach (array_merge($calls[1], $paths[1]) as $group) {
            $used[$group][] = $file->getRelativePathname();
        }
    }

    expect($used)->not->toBeEmpty();

    $missing = array_diff_key($used, array_flip(FrontendMessages::groups('en-US')));

    expect($missing)->toBe([], 'Add these groups to FrontendMessages::WEB_APP');
});
