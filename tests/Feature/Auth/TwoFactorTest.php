<?php

use App\Models\User;
use App\Services\PendingLoginService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

/*
|--------------------------------------------------------------------------
| Two-Factor Authentication
|--------------------------------------------------------------------------
|
| 2FA uses a pending-login model: valid credentials for a 2FA-enabled user do
| NOT authenticate the session. Instead a pending login (auth.pending) is
| created and the user is sent to the challenge at /login?step=2fa, where a
| code is submitted to POST /login/2fa.
|
*/

it('redirects a 2fa user to the challenge step after valid credentials', function () {
    $user = User::factory()->create([
        '2fa_enabled' => true,
        '2fa_secret' => 'TESTSECRETKEY123',
    ]);
    $user->refresh();

    $this->post('/login', [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('login', ['step' => PendingLoginService::STEP_2FA]));

    // Credentials verified but the session is NOT yet authenticated.
    $this->assertGuest();

    // A pending 2FA login was recorded.
    expect(session(PendingLoginService::SESSION_KEY.'.step'))
        ->toBe(PendingLoginService::STEP_2FA);
});

it('renders the 2fa challenge page for a pending login', function () {
    $user = User::factory()->create([
        '2fa_enabled' => true,
        '2fa_secret' => 'TESTSECRETKEY123',
    ]);
    $user->refresh();

    $this->withSession([
        PendingLoginService::SESSION_KEY => [
            'user_id' => $user->id,
            'email' => $user->email,
            'remember' => false,
            'step' => PendingLoginService::STEP_2FA,
            'attempts' => 0,
            'expires_at' => now()->addSeconds(PendingLoginService::TTL_SECONDS)->getTimestamp(),
        ],
    ])
        ->get(route('login', ['step' => PendingLoginService::STEP_2FA]))
        ->assertOk();
});

it('sends the old 2fa settings pages to the new one', function (string $url) {
    $this->get($url)->assertRedirect('/settings/security/two-factor');
})->with(['/settings/security/2fa/setup', '/settings/security/2fa/recovery-codes']);

it('requires the password to see 2fa recovery codes', function () {
    $user = User::factory()->create([
        '2fa_enabled' => true,
        '2fa_secret' => 'TESTSECRETKEY123',
        '2fa_backup_codes' => json_encode(['BACKUPCODEONE12345678901']),
    ]);
    actingAsApi($user);

    $this->postJson('/api/v1.2/settings/security/two-factor/recovery-codes')
        ->assertJsonValidationErrors('password');

    $this->postJson('/api/v1.2/settings/security/two-factor/recovery-codes', ['password' => 'password'])
        ->assertOk()
        ->assertJsonPath('backup_codes', ['BACKUPCODEONE12345678901']);
});
