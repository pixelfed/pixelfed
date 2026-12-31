<?php

use App\Models\Profile;
use App\Models\User;
use App\Models\UserFilter;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

/*
|--------------------------------------------------------------------------
| Account Mute/Block Tests
|--------------------------------------------------------------------------
*/

describe('mute', function () {
    it('mutes another user', function () {
        $user = User::factory()->create();
        $user->refresh();
        $target = User::factory()->create();
        $target->refresh();

        actingAsApi($user);

        $this->postJson("/api/v1/accounts/{$target->profile_id}/mute")
            ->assertOk();

        expect(UserFilter::where('user_id', $user->profile_id)
            ->where('filterable_id', $target->profile_id)
            ->where('filter_type', 'mute')
            ->exists()
        )->toBeTrue();
    });

    it('prevents muting yourself', function () {
        $user = User::factory()->create();
        $user->refresh();

        actingAsApi($user);

        $response = $this->postJson("/api/v1/accounts/{$user->profile_id}/mute");

        expect($response->status())->toBeGreaterThanOrEqual(400);

        expect(UserFilter::where('user_id', $user->profile_id)->exists())->toBeFalse();
    });

    it('unmutes a previously muted user', function () {
        $user = User::factory()->create();
        $user->refresh();
        $target = User::factory()->create();
        $target->refresh();

        UserFilter::create([
            'user_id' => $user->profile_id,
            'filterable_id' => $target->profile_id,
            'filterable_type' => Profile::class,
            'filter_type' => 'mute',
        ]);

        actingAsApi($user);

        $this->postJson("/api/v1/accounts/{$target->profile_id}/unmute")
            ->assertOk();

        expect(UserFilter::where('user_id', $user->profile_id)
            ->where('filterable_id', $target->profile_id)
            ->where('filter_type', 'mute')
            ->exists()
        )->toBeFalse();
    });
});

describe('block', function () {
    it('blocks another user', function () {
        $user = User::factory()->create();
        $user->refresh();
        $target = User::factory()->create();
        $target->refresh();

        actingAsApi($user);

        $this->postJson("/api/v1/accounts/{$target->profile_id}/block")
            ->assertOk();

        expect(UserFilter::where('user_id', $user->profile_id)
            ->where('filterable_id', $target->profile_id)
            ->where('filter_type', 'block')
            ->exists()
        )->toBeTrue();
    });

    it('prevents blocking yourself', function () {
        $user = User::factory()->create();
        $user->refresh();

        actingAsApi($user);

        $this->postJson("/api/v1/accounts/{$user->profile_id}/block")
            ->assertStatus(400);

        expect(UserFilter::where('user_id', $user->profile_id)->exists())->toBeFalse();
    });

    it('prevents blocking an admin', function () {
        $user = User::factory()->create();
        $user->refresh();
        $admin = User::factory()->admin()->create();
        $admin->refresh();

        actingAsApi($user);

        $this->postJson("/api/v1/accounts/{$admin->profile_id}/block")
            ->assertStatus(400);
    });

});
