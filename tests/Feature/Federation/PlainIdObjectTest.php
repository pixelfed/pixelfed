<?php

use App\Jobs\StatusPipeline\RemoteStatusDelete;
use App\Models\FollowRequest;
use App\Models\Profile;
use App\Models\Status;
use App\Models\User;
use App\Util\ActivityPub\Inbox;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Queue::fake();

    config(['federation.activitypub.enabled' => true]);
});

function plainIdLocal(): Profile
{
    $user = User::factory()->create();
    $user->refresh();

    return $user->profile;
}

function plainIdRemote(string $domain = 'remote.example', string $username = 'foo'): Profile
{
    $actor = "https://{$domain}/user/{$username}";

    Cache::put(
        'helpers:url:public-ips:v2:'.hash('xxh128', $domain),
        ['state' => 'ok', 'ips' => ['203.0.113.40']],
        3600
    );

    return Profile::factory()->remote()->create([
        'domain' => $domain,
        'username' => "@{$username}@{$domain}",
        'remote_url' => $actor,
        'inbox_url' => "{$actor}/inbox",
        'sharedInbox' => "https://{$domain}/inbox",
        'key_id' => "{$actor}#main-key",
        'last_fetched_at' => now(),
    ]);
}

function plainIdActivity(Profile $actor, string $type, mixed $object): array
{
    return [
        '@context' => 'https://www.w3.org/ns/activitystreams',
        'id' => $actor->remote_url.'/activity/1234',
        'type' => $type,
        'actor' => $actor->remote_url,
        'object' => $object,
    ];
}

it('rejects a follow when the object is the Follow id', function () {
    $local = plainIdLocal();
    $remote = plainIdRemote();
    FollowRequest::create([
        'follower_id' => $local->id,
        'following_id' => $remote->id,
    ]);

    (new Inbox([], $local, plainIdActivity($remote, 'Reject', $local->permalink('#follows/'.$remote->id))))->handle();

    expect(FollowRequest::whereFollowerId($local->id)->whereFollowingId($remote->id)->exists())->toBeFalse();
});

it('rejects a follow when the object is an embedded Follow with only an id', function () {
    $local = plainIdLocal();
    $remote = plainIdRemote();
    FollowRequest::create([
        'follower_id' => $local->id,
        'following_id' => $remote->id,
    ]);

    (new Inbox([], $local, plainIdActivity($remote, 'Reject', [
        'id' => $local->permalink('#follows/'.$remote->id),
        'type' => 'Follow',
    ])))->handle();

    expect(FollowRequest::whereFollowerId($local->id)->whereFollowingId($remote->id)->exists())->toBeFalse();
});

it('ignores a Reject from someone other than the followed account', function () {
    $local = plainIdLocal();
    $remote = plainIdRemote();
    $other = plainIdRemote('other.example', 'mallory');
    FollowRequest::create([
        'follower_id' => $local->id,
        'following_id' => $remote->id,
    ]);

    (new Inbox([], $local, plainIdActivity($other, 'Reject', $local->permalink('#follows/'.$remote->id))))->handle();

    expect(FollowRequest::whereFollowerId($local->id)->whereFollowingId($remote->id)->exists())->toBeTrue();
});

it('deletes a status when the Delete object is its id', function () {
    $local = plainIdLocal();
    $remote = plainIdRemote();
    $status = Status::factory()->create([
        'profile_id' => $remote->id,
        'object_url' => 'https://remote.example/p/foo/1234',
        'url' => 'https://remote.example/p/foo/1234',
    ]);

    (new Inbox([], $local, plainIdActivity($remote, 'Delete', $status->object_url)))->handle();

    Queue::assertPushed(RemoteStatusDelete::class);
});

it('ignores a plain id Delete from another host', function () {
    $local = plainIdLocal();
    $remote = plainIdRemote();
    $other = plainIdRemote('other.example', 'mallory');
    $status = Status::factory()->create([
        'profile_id' => $remote->id,
        'object_url' => 'https://remote.example/p/foo/1234',
        'url' => 'https://remote.example/p/foo/1234',
    ]);

    (new Inbox([], $local, plainIdActivity($other, 'Delete', $status->object_url)))->handle();

    Queue::assertNotPushed(RemoteStatusDelete::class);
});

it('undoes a pending follow when the object is the Follow id', function () {
    $local = plainIdLocal();
    $remote = plainIdRemote();
    $followId = 'https://remote.example/users/foo/follows/1234';
    FollowRequest::create([
        'follower_id' => $remote->id,
        'following_id' => $local->id,
        'activity' => [
            'id' => $followId,
            'actor' => $remote->remote_url,
            'object' => $local->permalink(),
            'type' => 'Follow',
        ],
    ]);

    (new Inbox([], $local, plainIdActivity($remote, 'Undo', $followId)))->handle();

    expect(FollowRequest::whereFollowerId($remote->id)->whereFollowingId($local->id)->exists())->toBeFalse();
});
