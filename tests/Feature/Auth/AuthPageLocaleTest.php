<?php

use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    config(['pixelfed.open_registration' => true]);
});

it('renders login and register in each locale', function (string $locale, string $path, string $key) {
    $this->withSession(['locale' => $locale])
        ->get($path)
        ->assertOk()
        ->assertSee('<html lang="'.$locale.'"', false)
        ->assertSee(trans($key, [], $locale), false);
})->with(function () {
    foreach (['en-US', 'de-DE'] as $locale) {
        yield "$locale login" => [$locale, '/login', 'frontend.auth.login.title'];
        yield "$locale register" => [$locale, '/register', 'frontend.auth.register.title'];
    }
});

it('uses Accept-Language for guests', function (string $header, string $expected) {
    $this->withHeader('Accept-Language', $header)
        ->get('/login')
        ->assertOk()
        ->assertSee('<html lang="'.$expected.'"', false);
})->with([
    'exact' => ['de-DE', 'de-DE'],
    'primary subtag' => ['de-AT,en;q=0.5', 'de-DE'],
    'quality order' => ['en-US;q=0.4,de-DE;q=0.9', 'de-DE'],
]);

it('prefers the session locale over Accept-Language', function () {
    $this->withSession(['locale' => 'en-US'])
        ->withHeader('Accept-Language', 'de-DE')
        ->get('/login')
        ->assertOk()
        ->assertSee('<html lang="en-US"', false);
});
