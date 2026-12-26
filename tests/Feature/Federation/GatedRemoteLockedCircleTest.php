<?php

use App\Models\Circle;
use App\Models\GatedConversation;
use App\Models\Profile;
use App\Models\Status;
use App\Services\Federation\GatedRemoteService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;

uses(LazilyRefreshDatabase::class);

/*
|--------------------------------------------------------------------------
| Locked remote Circle posts
|--------------------------------------------------------------------------
|
| A Circle post published with comments locked names only the author in
| canReply.automaticApproval, while canLike still names the Circle.
| circleFor() only intersected the audience with canReply, so such a post
| was dropped entirely and the later unlock Update was ignored because
| the post was never stored. It must be stored as a locked Circle post.
|
*/

beforeEach(function () {
    Queue::fake();
    Redis::spy();

    config([
        'instance.enable_cc' => false,
        'federation.activitypub.enabled' => true,
        'federation.protected_comments.enabled' => true,
    ]);
});

function lockedCircleAuthor(): Profile
{
    return Profile::factory()->remote()->create([
        'domain' => 'remote.example',
        'username' => '@alice@remote.example',
        'remote_url' => 'https://remote.example/users/alice',
        'followers_url' => 'https://remote.example/users/alice/followers',
    ]);
}

function deliverLockedCirclePost(Profile $author, array $canReply, array $canLike): void
{
    $actor = 'https://remote.example/users/alice';
    $circle = 'https://remote.example/circles/1';

    GatedRemoteService::storeRoot([
        'actor' => $actor,
        'object' => [
            'id' => 'https://remote.example/users/alice/statuses/1',
            'type' => 'GatedNote',
            'attributedTo' => $actor,
            'context' => 'https://remote.example/users/alice/statuses/1/context',
            'published' => now()->subMinute()->toIso8601String(),
            'content' => '<p>circle post</p>',
            'to' => [$circle],
            'cc' => [],
            'interactionPolicy' => [
                'canReply' => ['automaticApproval' => $canReply, 'manualApproval' => []],
                'canLike' => ['automaticApproval' => $canLike, 'manualApproval' => []],
            ],
        ],
    ], $author);
}

it('stores a Circle post published with comments locked', function () {
    $author = lockedCircleAuthor();
    $circle = Circle::create([
        'profile_id' => $author->id,
        'remote_url' => 'https://remote.example/circles/1',
        'name' => 'Friends',
        'scope' => 'private',
        'active' => true,
    ]);

    // Locked: canReply names only the author, canLike still names the Circle.
    deliverLockedCirclePost(
        $author,
        ['https://remote.example/users/alice'],
        ['https://remote.example/users/alice', 'https://remote.example/circles/1']
    );

    $status = Status::query()->where('object_url', 'https://remote.example/users/alice/statuses/1')->first();
    expect($status)->not->toBeNull()
        ->and($status->scope)->toBe('circle');

    $conversation = GatedConversation::query()->where('status_id', $status->id)->first();
    expect($conversation)->not->toBeNull()
        ->and((int) $conversation->circle_id)->toBe((int) $circle->id)
        ->and((int) $conversation->reply_policy)->toBe(GatedConversation::POLICY_CIRCLE)
        ->and($conversation->locked_at)->not->toBeNull();
});

it('still stores an unlocked Circle post', function () {
    $author = lockedCircleAuthor();
    Circle::create([
        'profile_id' => $author->id,
        'remote_url' => 'https://remote.example/circles/1',
        'name' => 'Friends',
        'scope' => 'private',
        'active' => true,
    ]);

    deliverLockedCirclePost(
        $author,
        ['https://remote.example/users/alice', 'https://remote.example/circles/1'],
        ['https://remote.example/users/alice', 'https://remote.example/circles/1']
    );

    $status = Status::query()->where('object_url', 'https://remote.example/users/alice/statuses/1')->first();
    expect($status)->not->toBeNull();

    $conversation = GatedConversation::query()->where('status_id', $status->id)->first();
    expect($conversation)->not->toBeNull()
        ->and($conversation->locked_at)->toBeNull();
});

it('does not store a post whose audience Circle is approved nowhere', function () {
    $author = lockedCircleAuthor();
    Circle::create([
        'profile_id' => $author->id,
        'remote_url' => 'https://remote.example/circles/1',
        'name' => 'Friends',
        'scope' => 'private',
        'active' => true,
    ]);

    deliverLockedCirclePost(
        $author,
        ['https://remote.example/users/alice'],
        ['https://www.w3.org/ns/activitystreams#Public']
    );

    expect(Status::query()->where('object_url', 'https://remote.example/users/alice/statuses/1')->exists())->toBeFalse();
});
