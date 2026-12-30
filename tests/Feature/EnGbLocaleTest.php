<?php

use App\Util\Localization\FrontendMessages;
use App\Util\Localization\Localization;

it('is listed as an available locale', function () {
    expect(Localization::languages())->toContain('en-GB');

    $entry = collect(Localization::locales())->firstWhere('code', 'en-GB');
    expect($entry['name'])->toBe('English (United Kingdom)');
});

it('uses British spelling where it differs', function () {
    app()->setLocale('en-GB');

    expect(__('helpcenter.helpcenter'))->toBe('Help Centre')
        ->and(__('settings.media.default_license'))->toBe('Default Licence')
        ->and(__('site.organize_and_share_collections_of_multiple_posts'))->toBe('Organise and share collections of multiple posts')
        ->and(__('validation.hex_color', ['attribute' => 'colour']))->toBe('The colour field must be a valid hexadecimal colour.');
});

it('falls back to en-US for every other string', function () {
    app()->setLocale('en-GB');

    expect(__('site.about'))->toBe(trans('site.about', [], 'en-US'))
        ->and(__('auth.failed'))->toBe(trans('auth.failed', [], 'en-US'))
        ->and(__('web.common.comment'))->toBe(trans('web.common.comment', [], 'en-US'));
});

it('only overrides keys that exist in en-US', function () {
    $flatten = function (array $lines, string $prefix = '') use (&$flatten): array {
        $out = [];
        foreach ($lines as $key => $value) {
            $path = $prefix === '' ? (string) $key : $prefix.'.'.$key;
            $out += is_array($value) ? $flatten($value, $path) : [$path => $value];
        }

        return $out;
    };

    foreach (glob(lang_path('en-GB/*.php')) as $file) {
        $group = basename($file, '.php');
        $source = $flatten(require lang_path("en-US/{$group}.php"));
        $british = $flatten(require $file);

        expect(array_diff_key($british, $source))->toBe([], $group);

        foreach ($british as $key => $value) {
            expect($value)->not->toBe($source[$key], "{$group}.{$key} is the same as en-US");
        }
    }
});

it('ships the British strings to the web app', function () {
    $messages = FrontendMessages::forLocale('en-GB');

    expect($messages['helpcenter']['helpcenter'])->toBe('Help Centre')
        ->and($messages)->not->toHaveKey('validation');
});

it('renders html lang en-GB for a British session', function () {
    $this->withSession(['locale' => 'en-GB'])
        ->get('/site/language')
        ->assertOk()
        ->assertSee('<html lang="en-GB"', false);
});
