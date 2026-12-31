<?php

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use PragmaRX\Google2FA\Google2FA;

uses(LazilyRefreshDatabase::class);

/*
|--------------------------------------------------------------------------
| 2FA setup must not expose backup codes before verification
|--------------------------------------------------------------------------
|
| Backup codes are created and returned only after the TOTP code verifies.
|
*/

beforeEach(function () {
    $this->withoutMiddleware(ThrottleRequests::class);
    config(['instance.enable_cc' => false]);
    $this->user = actingAsApi(User::factory()->create(['2fa_enabled' => false]));
});

it('requires the password to start the setup', function () {
    $this->postJson('/api/v1.2/settings/security/two-factor/setup')
        ->assertJsonValidationErrors('password');

    expect($this->user->fresh()->{'2fa_secret'})->toBeNull();
});

it('does not return or persist backup codes when the setup starts', function () {
    $this->postJson('/api/v1.2/settings/security/two-factor/setup', ['password' => 'password'])
        ->assertOk()
        ->assertJsonStructure(['secret', 'otpauth_url', 'qr_code'])
        ->assertJsonMissingPath('backup_codes');

    $user = $this->user->fresh();

    expect($user->{'2fa_secret'})->not->toBeNull()
        ->and($user->{'2fa_backup_codes'})->toBeNull()
        ->and((bool) $user->{'2fa_enabled'})->toBeFalse();
});

it('generates backup codes only after a valid code is verified', function () {
    $secret = (new Google2FA)->generateSecretKey(32);
    $this->user->{'2fa_secret'} = $secret;
    $this->user->save();

    $codes = $this->postJson('/api/v1.2/settings/security/two-factor/confirm', ['code' => (new Google2FA)->getCurrentOtp($secret)])
        ->assertOk()
        ->assertJsonPath('two_factor.enabled', true)
        ->json('backup_codes');

    $user = $this->user->fresh();

    expect($codes)->toBeArray()->not->toBeEmpty()
        ->and((bool) $user->{'2fa_enabled'})->toBeTrue()
        ->and(json_decode($user->{'2fa_backup_codes'}, true))->toBe($codes);
});

it('does not generate backup codes on an invalid verification', function () {
    $this->user->{'2fa_secret'} = (new Google2FA)->generateSecretKey(32);
    $this->user->save();

    $this->postJson('/api/v1.2/settings/security/two-factor/confirm', ['code' => '000000'])
        ->assertJsonValidationErrors('code');

    $user = $this->user->fresh();

    expect((bool) $user->{'2fa_enabled'})->toBeFalse()
        ->and($user->{'2fa_backup_codes'})->toBeNull();
});
