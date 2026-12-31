<?php

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;

uses(LazilyRefreshDatabase::class);

/*
|--------------------------------------------------------------------------
| Password Confirmation (Sudo Mode)
|--------------------------------------------------------------------------
*/

beforeEach(function () {
    // password.confirm is throttled; clear limiter state so earlier tests in
    // the shared-process suite do not push these requests into a 429.
    Cache::flush();
});

it('renders the password confirmation page', function () {
    $user = User::factory()->create();
    $user->refresh();

    $this->actingAs($user)
        ->get(route('password.confirm'))
        ->assertOk()
        ->assertSee('name="password"', false);
});

it('confirms password with correct credentials', function () {
    $user = User::factory()->create([
        'password' => Hash::make('my-password'),
    ]);
    $user->refresh();

    $this->actingAs($user)
        ->post('/i/auth/sudo', [
            'password' => 'my-password',
        ])->assertRedirect();

    $this->actingAs($user)
        ->get('/settings/developers')
        ->assertOk();
});

it('rejects password confirmation with wrong password', function () {
    $user = User::factory()->create([
        'password' => Hash::make('my-password'),
    ]);
    $user->refresh();

    $this->actingAs($user)
        ->post('/i/auth/sudo', [
            'password' => 'wrong-password',
        ])->assertRedirect()
        ->assertSessionHasErrors('password');
});

it('redirects protected routes to password confirmation', function () {
    $user = User::factory()->create();
    $user->refresh();

    $protectedRoutes = [
        '/settings/developers',
        '/oauth/clients',
        '/oauth/personal-access-tokens',
    ];

    foreach ($protectedRoutes as $route) {
        $this->actingAs($user)
            ->get($route)
            ->assertRedirect(route('password.confirm'));
    }
});
