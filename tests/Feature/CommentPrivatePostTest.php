<?php

use App\Models\Follower;
use App\Models\Status;
use App\Models\User;
use App\Services\FollowerService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

/*
|--------------------------------------------------------------------------
| Comment on Private Post - Access Control Tests
|--------------------------------------------------------------------------
|
| Ensures that non-followers are denied and followers are allowed to
| comment on private posts.
|
*/

describe('commenting on private posts', function () {
    it('denies non-follower from commenting on a private post', function () {
        $owner = User::factory()->create(['last_active_at' => now()]);
        $owner->refresh();

        $commenter = User::factory()->create(['last_active_at' => now()]);
        $commenter->refresh();

        $status = Status::factory()->private()->create([
            'profile_id' => $owner->profile->id,
        ]);

        actingAsApi($commenter);

        $this->postJson('/api/v1/statuses', [
            'in_reply_to_id' => (string) $status->id,
            'status' => 'This should be denied',
        ])->assertNotFound();
    });

    it('allows a follower to comment on a private post', function () {
        $owner = User::factory()->create(['last_active_at' => now()]);
        $owner->refresh();

        $commenter = User::factory()->create(['last_active_at' => now()]);
        $commenter->refresh();

        Follower::create([
            'profile_id' => $commenter->profile->id,
            'following_id' => $owner->profile->id,
        ]);

        FollowerService::add($commenter->profile->id, $owner->profile->id);

        $status = Status::factory()->private()->create([
            'profile_id' => $owner->profile->id,
        ]);

        actingAsApi($commenter);

        $this->postJson('/api/v1/statuses', [
            'in_reply_to_id' => (string) $status->id,
            'status' => 'This should be allowed',
        ])->assertOk();

        expect(Status::where('in_reply_to_id', $status->id)->value('scope'))->toBe('private');
    });

    it('allows the post owner to comment on their own private post', function () {
        $owner = User::factory()->create(['last_active_at' => now()]);
        $owner->refresh();

        $status = Status::factory()->private()->create([
            'profile_id' => $owner->profile->id,
        ]);

        actingAsApi($owner);

        $this->postJson('/api/v1/statuses', [
            'in_reply_to_id' => (string) $status->id,
            'status' => 'Owner commenting on own post',
        ])->assertOk();

        expect(Status::where('in_reply_to_id', $status->id)->value('scope'))->toBe('private');
    });

    it('denies unauthenticated users from commenting', function () {
        $owner = User::factory()->create(['last_active_at' => now()]);
        $owner->refresh();

        $status = Status::factory()->private()->create([
            'profile_id' => $owner->profile->id,
        ]);

        $this->postJson('/api/v1/statuses', [
            'in_reply_to_id' => (string) $status->id,
            'status' => 'Anonymous comment',
        ])->assertUnauthorized();
    });
});
