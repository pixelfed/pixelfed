<?php

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

it('preserves crawlable=false when saving privacy while account is private', function () {
    $user = User::factory()->create();
    $user->refresh();
    $user->settings->update(['crawlable' => false]);
    $user->profile->update(['is_private' => true]);

    actingAsApi($user);

    $this->putJson('/api/v1.2/settings/privacy', ['crawlable' => true])
        ->assertOk()
        ->assertJsonPath('crawlable', false);

    expect((bool) $user->settings()->first()->crawlable)->toBeFalse();
});

it('still toggles crawlable when the account is public', function () {
    $user = User::factory()->create();
    $user->refresh();
    $user->settings->update(['crawlable' => false]);
    $user->profile->update(['is_private' => false]);

    actingAsApi($user);

    $this->putJson('/api/v1.2/settings/privacy', ['crawlable' => true])
        ->assertOk()
        ->assertJsonPath('crawlable', true);

    expect((bool) $user->settings()->first()->crawlable)->toBeTrue();
});
