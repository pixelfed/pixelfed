<?php

use App\Mail\CuratedRegisterRejectUser;
use App\Models\CuratedRegister;
use App\Models\CuratedRegisterActivity;
use App\Services\CuratedOnboardingService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    Mail::fake();
    $this->travelTo(Carbon::parse('2026-12-20 12:00:00'));
});

function obqApplication(string $name, array $attributes = []): CuratedRegister
{
    return CuratedRegister::query()->create(array_merge([
        'email' => "{$name}@example.com",
        'username' => $name,
        'password' => bcrypt('password'),
        'ip_address' => '127.0.0.1',
        'verify_code' => 'code-'.$name,
        'reason_to_join' => 'I take photos',
        'email_verified_at' => now(),
        'created_at' => now(),
    ], $attributes));
}

function obqActivity(CuratedRegister $record, string $type, Carbon $at): void
{
    CuratedRegisterActivity::query()->create([
        'register_id' => $record->id,
        'type' => $type,
        'message' => 'Hello there',
        'from_admin' => $type === 'request_details',
        'from_user' => $type === 'user_response',
        'created_at' => $at,
    ]);
}

it('only counts time spent waiting on staff in the average wait', function () {
    $stalled = obqApplication('stalled', [
        'created_at' => now()->subDays(400),
        'email_verified_at' => now()->subDays(400),
        'is_awaiting_more_info' => true,
    ]);
    obqActivity($stalled, 'request_details', now()->subDays(399));

    $quick = obqApplication('quick', [
        'created_at' => now()->subDays(3),
        'email_verified_at' => now()->subDays(3),
    ]);

    $replied = obqApplication('replied', [
        'created_at' => now()->subDays(10),
        'email_verified_at' => now()->subDays(10),
    ]);
    obqActivity($replied, 'request_details', now()->subDays(9));
    obqActivity($replied, 'user_response', now()->subDays(5));

    foreach ([$stalled, $quick, $replied] as $record) {
        $record->forceFill(['is_closed' => true, 'is_rejected' => $record->is($stalled), 'is_approved' => ! $record->is($stalled), 'action_taken_at' => $record->is($replied) ? now()->subDays(4) : now()])->save();
    }

    actingAsAdminApi();

    $this->getJson('/api/v1.2/admin/onboarding')
        ->assertOk()
        ->assertJsonPath('stats.average_wait', 2 * 86400)
        ->assertJsonPath('stats.approved_month', 2)
        ->assertJsonPath('stats.rejected_month', 1);
});

it('closes an unconfirmed application without emailing them', function () {
    $record = obqApplication('ghost', ['email_verified_at' => null]);

    actingAsAdminApi();

    $this->postJson("/api/v1.2/admin/onboarding/{$record->id}/reject", ['notify' => true])
        ->assertOk()
        ->assertJsonPath('state', 'closed');

    Mail::assertNothingSent();

    $this->getJson('/api/v1.2/admin/onboarding?status=decided')
        ->assertOk()
        ->assertJsonPath('data.0.id', (string) $record->id)
        ->assertJsonPath('data.0.state', 'closed')
        ->assertJsonPath('stats.rejected_month', 0)
        ->assertJsonPath('stats.unverified', 0);
});

it('rejects with or without an email', function () {
    $loud = obqApplication('loud');
    $quiet = obqApplication('quiet');

    actingAsAdminApi();

    $this->postJson("/api/v1.2/admin/onboarding/{$quiet->id}/reject", ['notify' => false])->assertOk()->assertJsonPath('state', 'rejected');
    Mail::assertNothingSent();

    $this->postJson("/api/v1.2/admin/onboarding/{$loud->id}/reject", ['notify' => true])->assertOk()->assertJsonPath('state', 'rejected');
    Mail::assertSent(CuratedRegisterRejectUser::class, fn ($mail) => $mail->hasTo('loud@example.com'));
});

it('still refuses to approve an unconfirmed application', function () {
    $record = obqApplication('early', ['email_verified_at' => null]);

    actingAsAdminApi();

    $this->postJson("/api/v1.2/admin/onboarding/{$record->id}/approve")->assertStatus(422);
});

it('closes every application whose confirmation link expired', function () {
    $old = obqApplication('old', ['email_verified_at' => null, 'created_at' => now()->subDays(CuratedOnboardingService::CONFIRM_DAYS + 1)]);
    $fresh = obqApplication('fresh', ['email_verified_at' => null, 'created_at' => now()->subDays(2)]);
    $waiting = obqApplication('waiting', ['created_at' => now()->subDays(60), 'email_verified_at' => now()->subDays(60)]);

    actingAsAdminApi();

    $this->getJson('/api/v1.2/admin/onboarding?status=unverified')->assertOk()->assertJsonPath('stats.expired', 1);

    $this->postJson('/api/v1.2/admin/onboarding/close-expired')
        ->assertOk()
        ->assertJsonPath('closed', 1)
        ->assertJsonPath('stats.expired', 0)
        ->assertJsonPath('stats.unverified', 1);

    expect($old->refresh()->is_closed)->toBeTrue()
        ->and($fresh->refresh()->is_closed)->toBeFalse()
        ->and($waiting->refresh()->is_closed)->toBeFalse();

    Mail::assertNothingSent();
});

it('closes expired applications from the daily command', function () {
    obqApplication('stale', ['email_verified_at' => null, 'created_at' => now()->subDays(30)]);

    $this->artisan('onboarding:close-expired')->assertSuccessful();

    expect(CuratedRegister::query()->where('is_closed', true)->count())->toBe(1);
});

it('shows admins the full email in the list and on the application', function () {
    $record = obqApplication('mailme', ['email' => 'mailme@photos.example']);

    actingAsAdminApi();

    $this->getJson("/api/v1.2/admin/onboarding/{$record->id}")->assertOk()->assertJsonPath('email', 'mailme@photos.example');
    $this->getJson('/api/v1.2/admin/onboarding')->assertOk()->assertJsonPath('data.0.email', 'mailme@photos.example');
});

it('lets someone apply again after their unconfirmed application closed', function () {
    $closed = obqApplication('again', ['email_verified_at' => null, 'is_closed' => true, 'is_rejected' => true]);
    obqActivity($closed, 'user_resend_email_confirmation', now());
    $rejected = obqApplication('kept', ['is_closed' => true, 'is_rejected' => true]);

    CuratedOnboardingService::releaseClosedUnverified('again@example.com', 'someone-else');
    CuratedOnboardingService::releaseClosedUnverified('kept@example.com', 'kept');

    expect(CuratedRegister::query()->whereKey($closed->id)->exists())->toBeFalse()
        ->and(CuratedRegisterActivity::query()->where('register_id', $closed->id)->exists())->toBeFalse()
        ->and(CuratedRegister::query()->whereKey($rejected->id)->exists())->toBeTrue();
});
