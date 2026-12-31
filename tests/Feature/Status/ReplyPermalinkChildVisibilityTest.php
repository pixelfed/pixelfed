<?php

use App\Models\Follower;
use App\Models\Status;
use App\Models\User;
use App\Services\FollowerService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

/*
|--------------------------------------------------------------------------
| Private child replies must not leak on the reply permalink page
|--------------------------------------------------------------------------
|
| A private reply may only be shown to its author and their followers, never to
| guests or non-followers.
|
*/

function makeUser(bool $private = false): User
{
    $user = User::factory()->create();
    $user->refresh();
    if ($private) {
        $user->profile->update(['is_private' => true]);
    }

    return $user;
}

function buildThreadWithChild(string $childScope, string $marker, bool $privateAuthor): array
{
    $pOwner = makeUser();
    $p = Status::factory()->create([
        'profile_id' => $pOwner->profile_id,
        'scope' => 'public',
        'type' => 'photo',
    ]);

    $rOwner = makeUser();
    $r = Status::factory()->create([
        'profile_id' => $rOwner->profile_id,
        'scope' => 'public',
        'type' => 'reply',
        'in_reply_to_id' => $p->id,
        'in_reply_to_profile_id' => $pOwner->profile_id,
    ]);

    $cOwner = makeUser($privateAuthor);
    $child = Status::factory()->create([
        'profile_id' => $cOwner->profile_id,
        'scope' => $childScope,
        'visibility' => $childScope,
        'type' => 'reply',
        'in_reply_to_id' => $r->id,
        'in_reply_to_profile_id' => $rOwner->profile_id,
        'rendered' => '<p>'.$marker.'</p>',
    ]);

    return compact('rOwner', 'r', 'cOwner', 'child');
}

function childReplyIds($test, Status $reply, ?User $viewer = null): array
{
    if ($viewer) {
        actingAsApi($viewer);
    }

    return $test->getJson("/api/v1.2/statuses/{$reply->id}/comments")
        ->assertOk()
        ->collect('data')
        ->pluck('id')
        ->map(fn ($id) => (int) $id)
        ->all();
}

it('hides a private child reply from a guest', function () {
    $marker = 'secretguest'.uniqid();
    ['rOwner' => $rOwner, 'r' => $r, 'cOwner' => $cOwner] = buildThreadWithChild('private', $marker, true);

    expect(childReplyIds($this, $r))->toBe([]);

    $this->get("/p/{$rOwner->profile->username}/{$r->id}")
        ->assertOk()
        ->assertDontSee($cOwner->profile->username)
        ->assertDontSee($marker);
});

it('hides a private child reply from a non-follower', function () {
    ['r' => $r] = buildThreadWithChild('private', 'secret', true);

    expect(childReplyIds($this, $r, makeUser()))->toBe([]);
});

it('shows a private child reply to its author', function () {
    ['r' => $r, 'cOwner' => $cOwner, 'child' => $child] = buildThreadWithChild('private', 'secret', true);

    expect(childReplyIds($this, $r, $cOwner))->toBe([(int) $child->id]);
});

it('shows a private child reply to a follower', function () {
    ['r' => $r, 'cOwner' => $cOwner, 'child' => $child] = buildThreadWithChild('private', 'secret', true);

    $viewer = makeUser();
    Follower::create([
        'profile_id' => $viewer->profile_id,
        'following_id' => $cOwner->profile_id,
        'local_profile' => true,
    ]);
    FollowerService::add($viewer->profile_id, $cOwner->profile_id);

    expect(childReplyIds($this, $r, $viewer))->toBe([(int) $child->id]);
});

it('shows a public child reply to a guest', function () {
    ['r' => $r, 'child' => $child] = buildThreadWithChild('public', 'hello', false);

    expect(childReplyIds($this, $r))->toBe([(int) $child->id]);
});
