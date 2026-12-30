<?php

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    config(['app.locale' => 'en-US']);
});

function guestLang(?string $header): string
{
    $request = test();
    if ($header !== null) {
        $request = $request->withHeader('Accept-Language', $header);
    }

    $html = $request->get('/login')->assertOk()->getContent();
    preg_match('/<html lang="([^"]+)"/', $html, $match);

    return $match[1] ?? '';
}

it('picks the guest language from Accept-Language', function (string $header, string $expected) {
    expect(guestLang($header))->toBe($expected);
})->with([
    'exact tag' => ['de-DE', 'de-DE'],
    'case-insensitive' => ['DE-de', 'de-DE'],
    'other region of the same language' => ['de-AT', 'de-DE'],
    'bare language' => ['fr', 'fr-FR'],
    'highest quality wins' => ['en-US;q=0.4, de-DE;q=0.9', 'de-DE'],
    'order breaks quality ties' => ['ja-JP, de-DE', 'ja-JP'],
    'skips unsupported languages' => ['xx-YY, it-IT;q=0.8', 'it-IT'],
    'tag without a region' => ['eo', 'eo'],
    'exact match on a regionless code' => ['la', 'la'],
]);

it('prefers the main variant when only the language matches', function (string $header, string $expected) {
    expect(guestLang($header))->toBe($expected);
})->with([
    'English' => ['en', 'en-US'],
    'Australian English' => ['en-AU', 'en-US'],
    'British English stays British' => ['en-GB', 'en-GB'],
    'Chinese' => ['zh', 'zh-CN'],
    'Traditional Chinese script' => ['zh-Hant', 'zh-TW'],
    'Hong Kong Chinese' => ['zh-HK', 'zh-TW'],
    'Simplified Chinese script' => ['zh-Hans-SG', 'zh-CN'],
    'Serbian' => ['sr', 'sr-Latn'],
    'Serbian Cyrillic script' => ['sr-Cyrl-RS', 'sr-Cyrl'],
    'Norwegian' => ['no', 'nb-NO'],
]);

it('falls back to the default locale', function (?string $header) {
    expect(guestLang($header))->toBe('en-US');
})->with([
    'no header' => [null],
    'empty header' => [''],
    'wildcard only' => ['*'],
    'unsupported only' => ['xx-YY, qq'],
    'refused with q=0' => ['de-DE;q=0'],
    'malformed' => [';;,,;q=abc'],
]);

it('keeps the session locale over Accept-Language', function () {
    $this->withSession(['locale' => 'fr-FR'])
        ->withHeader('Accept-Language', 'de-DE')
        ->get('/login')
        ->assertOk()
        ->assertSee('<html lang="fr-FR"', false);
});

it('does not negotiate for signed in users', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->withHeader('Accept-Language', 'de-DE')
        ->get('/site/language')
        ->assertOk()
        ->assertSee('<html lang="en-US"', false);
});

it('does not store the negotiated locale in the session', function () {
    $this->withHeader('Accept-Language', 'de-DE')->get('/login')->assertOk();

    expect(session()->has('locale'))->toBeFalse();
});

it('tells caches the page depends on Accept-Language', function () {
    $this->withHeader('Accept-Language', 'de-DE')
        ->get('/login')
        ->assertOk()
        ->assertHeader('Vary');

    expect($this->withHeader('Accept-Language', 'de-DE')->get('/login')->headers->get('Vary'))
        ->toContain('Accept-Language');
});
