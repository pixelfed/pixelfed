<?php

use App\Models\Follower;
use App\Models\Profile;
use App\Models\Status;
use App\Models\User;
use App\Models\UserFilter;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Laravel\Passport\Passport;

uses(LazilyRefreshDatabase::class);

/*
|--------------------------------------------------------------------------
| Account Privacy Tests
|--------------------------------------------------------------------------
*/

describe('private profiles', function () {
    it('hides statuses from non-followers on private profile', function () {
        $user = User::factory()->create();
        $user->refresh();
        $private = User::factory()->create();
        $private->refresh();
        $private->profile->update(['is_private' => true]);

        Status::factory()->create([
            'profile_id' => $private->profile_id,
            'type' => 'photo',
            'scope' => 'private',
            'visibility' => 'private',
        ]);

        Passport::actingAs($user, ['read']);

        $this->getJson("/api/v1/accounts/{$private->profile_id}/statuses")
            ->assertOk()
            ->assertJson([]);
    });

    it('shows statuses to followers of a private profile', function () {
        $user = User::factory()->create();
        $user->refresh();
        $private = User::factory()->create();
        $private->refresh();
        $private->profile->update(['is_private' => true]);

        Status::factory()->create([
            'profile_id' => $private->profile_id,
            'type' => 'photo',
            'scope' => 'private',
            'visibility' => 'private',
        ]);

        Follower::create([
            'profile_id' => $user->profile_id,
            'following_id' => $private->profile_id,
        ]);

        Passport::actingAs($user, ['read']);

        $this->getJson("/api/v1/accounts/{$private->profile_id}/statuses")
            ->assertOk();
    });
});

describe('blocked users', function () {
    it('returns empty when viewing a profile that blocked you', function () {
        $user = User::factory()->create();
        $user->refresh();
        $blocker = User::factory()->create();
        $blocker->refresh();

        Status::factory()->count(3)->create([
            'profile_id' => $blocker->profile_id,
            'type' => 'photo',
            'scope' => 'public',
        ]);

        // Blocker blocks the user
        UserFilter::create([
            'user_id' => $blocker->profile_id,
            'filterable_id' => $user->profile_id,
            'filterable_type' => Profile::class,
            'filter_type' => 'block',
        ]);

        Passport::actingAs($user, ['read']);

        $this->getJson("/api/v1/accounts/{$blocker->profile_id}/statuses")
            ->assertOk()
            ->assertExactJson([]);
    });
});

describe('privacy settings', function () {
    it('toggles account privacy to private', function () {
        $user = User::factory()->create();
        $user->refresh();

        actingAsApi($user);

        $this->putJson('/api/v1.2/settings/privacy', ['is_private' => true])
            ->assertOk()
            ->assertJsonPath('is_private', true);

        $user->profile->refresh();
        expect((bool) $user->profile->is_private)->toBeTrue();
    });

    it('toggles account privacy to public', function () {
        $user = User::factory()->create();
        $user->refresh();
        $user->profile->update(['is_private' => true]);

        actingAsApi($user);

        $this->putJson('/api/v1.2/settings/privacy', ['is_private' => false])
            ->assertOk()
            ->assertJsonPath('is_private', false);

        $user->profile->refresh();
        expect((bool) $user->profile->is_private)->toBeFalse();
    });
});
