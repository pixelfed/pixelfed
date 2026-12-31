<?php

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    // password.confirm is throttled; clear limiter state so earlier tests in
    // the shared-process suite do not push these requests into a 429.
    Cache::flush();
});

/*
|--------------------------------------------------------------------------
| Password confirmation redirect param
|--------------------------------------------------------------------------
|
| confirmPassword must honor a same-origin redirect param so the user returns
| to the page they came from, and ignore an off-site one.
|
*/

it('honors a same-origin redirect param through the password confirmation round-trip', function () {
    $user = User::factory()->create(['password' => Hash::make('secret-password')]);
    $user->refresh();

    // Visiting the sudo screen with a redirect param records the intended URL.
    $this->actingAs($user)
        ->get(route('password.confirm', ['redirect' => '/settings/privacy']))
        ->assertOk();

    // Confirming the password returns the user to that intended URL.
    $this->actingAs($user)
        ->post(route('password.confirm'), ['password' => 'secret-password'])
        ->assertRedirect('/settings/privacy');
});

it('ignores an off-site redirect param to prevent open redirects', function () {
    $user = User::factory()->create(['password' => Hash::make('secret-password')]);
    $user->refresh();

    $this->actingAs($user)
        ->get(route('password.confirm', ['redirect' => 'https://evil.test/phish']))
        ->assertOk();

    // The off-site URL must not become the intended redirect.
    $this->actingAs($user)
        ->post(route('password.confirm'), ['password' => 'secret-password'])
        ->assertRedirect();

    expect(session('url.intended'))->not->toBe('https://evil.test/phish');
});
