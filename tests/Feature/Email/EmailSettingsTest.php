<?php

use App\Models\User;
use App\Services\Email\EmailPreferenceService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Laravel\Passport\Passport;

uses(LazilyRefreshDatabase::class);

it('lets people choose their emails', function () {
    $user = User::factory()->create()->refresh();
    Passport::actingAs($user, ['read', 'write']);

    $this->getJson('/api/v1.2/settings/notifications')
        ->assertOk()
        ->assertJson(['email_digest_available' => false, 'email_inactive_available' => false, 'email_digest' => false, 'email_inactive' => true]);

    config(['instance.emails.digest.enabled' => true]);

    $this->putJson('/api/v1.2/settings/notifications', ['email_digest' => true, 'email_inactive' => false])
        ->assertOk()
        ->assertJson(['email_digest_available' => true, 'email_digest' => true, 'email_inactive' => false]);

    expect(EmailPreferenceService::wants($user->id, EmailPreferenceService::DIGEST))->toBeTrue();
});

it('lets admins turn the emails on', function () {
    config(['instance.enable_cc' => true]);
    actingAsAdminApi();

    $this->getJson('/api/v1.2/admin/settings')
        ->assertOk()
        ->assertJsonPath('emails', ['digest' => false, 'inactive' => false, 'daily_limit' => 500]);

    $this->putJson('/api/v1.2/admin/settings', ['emails' => ['digest' => true, 'daily_limit' => 2000]])
        ->assertOk()
        ->assertJsonPath('emails', ['digest' => true, 'inactive' => false, 'daily_limit' => 2000]);

    expect(EmailPreferenceService::enabled(EmailPreferenceService::DIGEST))->toBeTrue()
        ->and(EmailPreferenceService::dailyLimit())->toBe(2000);
});
