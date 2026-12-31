<?php

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

it('clears is_suggestable when an account goes private', function () {
    $user = User::factory()->create();
    $user->refresh();
    $user->profile->is_suggestable = true;
    $user->profile->save();

    actingAsApi($user);

    $this->postJson('/api/v1.2/settings/privacy/private', ['mode' => 'keep-all', 'password' => 'password'])
        ->assertOk();

    $profile = $user->profile->fresh();

    expect((bool) $profile->is_private)->toBeTrue()
        ->and((bool) $profile->is_suggestable)->toBeFalse();
});

it('does not let a private account turn is_suggestable back on', function () {
    $user = User::factory()->create();
    $user->refresh();
    $user->profile->update(['is_private' => true, 'is_suggestable' => false]);

    actingAsApi($user);

    $this->putJson('/api/v1.2/settings/privacy', ['is_suggestable' => true])
        ->assertOk()
        ->assertJsonPath('is_suggestable', false);
});
