<?php

use App\Mail\PasswordChange;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

uses(LazilyRefreshDatabase::class);

describe('profile update', function () {
    beforeEach(function () {
        $this->user = actingAsApi(User::factory()->create());
    });

    it('updates the display name', function () {
        $this->patchJson('/api/v1/accounts/update_credentials', ['display_name' => 'New Display Name'])
            ->assertOk();

        expect($this->user->profile->fresh()->name)->toBe('New Display Name');
    });

    it('updates the bio', function () {
        $this->patchJson('/api/v1/accounts/update_credentials', ['note' => 'This is my updated bio'])
            ->assertOk();

        expect($this->user->profile->fresh()->bio)->toContain('This is my updated bio');
    });

    it('rejects a bio exceeding max length', function () {
        $this->patchJson('/api/v1/accounts/update_credentials', ['note' => str_repeat('a', config('pixelfed.max_bio_length', 125) + 10)])
            ->assertJsonValidationErrors('note');
    });

    it('does not save an invalid website URL', function () {
        $this->patchJson('/api/v1/accounts/update_credentials', ['website' => 'not-a-url'])
            ->assertOk();

        expect($this->user->profile->fresh()->website)->toBeNull();
    });

    it('accepts a valid website URL', function () {
        $this->patchJson('/api/v1/accounts/update_credentials', ['website' => 'https://example.com'])
            ->assertOk();

        expect($this->user->profile->fresh()->website)->toBe('https://example.com');
    });
});

describe('password change', function () {
    beforeEach(function () {
        Mail::fake();
        $this->user = actingAsApi(User::factory()->create(['password' => Hash::make('old-password')]));
    });

    it('changes password with correct current password', function () {
        $this->postJson('/api/v1.2/settings/password', [
            'current_password' => 'old-password',
            'password' => 'new-secure-pass-123',
            'password_confirmation' => 'new-secure-pass-123',
        ])->assertOk();

        expect(Hash::check('new-secure-pass-123', $this->user->fresh()->password))->toBeTrue();
        Mail::assertSent(PasswordChange::class);
    });

    it('rejects a password change', function (array $input, string $field) {
        $this->postJson('/api/v1.2/settings/password', [
            ...$input,
            'password_confirmation' => $input['password'],
        ])->assertJsonValidationErrors($field);

        expect(Hash::check('old-password', $this->user->fresh()->password))->toBeTrue();
        Mail::assertNothingSent();
    })->with([
        'wrong current password' => [['current_password' => 'wrong-password', 'password' => 'new-secure-pass-123'], 'current_password'],
        'no current password' => [['password' => 'new-secure-pass-123'], 'current_password'],
        'same as current' => [['current_password' => 'old-password', 'password' => 'old-password'], 'password'],
        'too short' => [['current_password' => 'old-password', 'password' => 'short'], 'password'],
    ]);
});
