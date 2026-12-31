<?php

use App\Federation\ActivityBuilders\RejectFollowActivityBuilder;
use App\Jobs\Federation\DeliverRejectFollow;
use App\Models\Follower;
use App\Models\Profile;
use App\Models\User;
use App\Util\ActivityPub\Inbox;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Laravel\Passport\Passport;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Redis::spy();
    Queue::fake();
    config(['federation.activitypub.enabled' => true]);

    $this->user = User::factory()->create()->refresh();
    $this->remote = rejectFollowRemote();
});

function rejectFollowRemote(string $domain = 'remote.example', string $username = 'mara'): Profile
{
    $actor = "https://{$domain}/users/{$username}";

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

function rejectFollowCreate(Profile $follower, Profile $target): Follower
{
    return Follower::create(['profile_id' => $follower->id, 'following_id' => $target->id]);
}

it('tells the other server when a remote follower is removed', function () {
    $follow = rejectFollowCreate($this->remote, $this->user->profile);
    Passport::actingAs($this->user, ['follow']);

    $this->postJson("/api/v1/accounts/{$this->remote->id}/remove_from_followers")->assertOk();

    Queue::assertPushed(DeliverRejectFollow::class, fn (DeliverRejectFollow $job) => $job->targetId === (int) $this->user->profile_id
        && $job->followerId === (int) $this->remote->id
        && $job->followId === (int) $follow->id);
});

it('does not send anything for a follower on this server', function () {
    $local = User::factory()->create()->refresh();
    rejectFollowCreate($local->profile, $this->user->profile);
    Passport::actingAs($this->user, ['follow']);

    $this->postJson("/api/v1/accounts/{$local->profile_id}/remove_from_followers")->assertOk();

    Queue::assertNotPushed(DeliverRejectFollow::class);
});

it('tells the other server when a remote follower is blocked', function () {
    rejectFollowCreate($this->remote, $this->user->profile);
    Passport::actingAs($this->user, ['write']);

    $this->postJson("/api/v1/accounts/{$this->remote->id}/block")->assertOk();

    Queue::assertPushed(DeliverRejectFollow::class, 1);
});

it('builds a reject that names both sides of the follow', function () {
    $activity = (new RejectFollowActivityBuilder)->build($this->user->profile, $this->remote, 42);

    expect($activity['type'])->toBe('Reject');
    expect($activity['actor'])->toBe($this->user->profile->permalink());
    expect($activity['object']['type'])->toBe('Follow');
    expect($activity['object']['actor'])->toBe($this->remote->remote_url);
    expect($activity['object']['object'])->toBe($this->user->profile->permalink());
});

it('stops following an account that rejects an accepted follow', function () {
    rejectFollowCreate($this->user->profile, $this->remote);

    (new Inbox(null, null, [
        '@context' => 'https://www.w3.org/ns/activitystreams',
        'id' => $this->remote->remote_url.'#rejects/follows/1',
        'type' => 'Reject',
        'actor' => $this->remote->remote_url,
        'object' => [
            'id' => $this->user->profile->permalink('#follows/'.$this->remote->id),
            'type' => 'Follow',
            'actor' => $this->user->profile->permalink(),
            'object' => $this->remote->remote_url,
        ],
    ]))->handle();

    expect(Follower::whereProfileId($this->user->profile_id)->whereFollowingId($this->remote->id)->exists())->toBeFalse();
});

it('leaves follows of other accounts alone when one account rejects', function () {
    $other = rejectFollowRemote('other.example', 'jo');
    rejectFollowCreate($this->user->profile, $this->remote);
    rejectFollowCreate($this->user->profile, $other);

    (new Inbox(null, null, [
        '@context' => 'https://www.w3.org/ns/activitystreams',
        'id' => $this->remote->remote_url.'#rejects/follows/1',
        'type' => 'Reject',
        'actor' => $this->remote->remote_url,
        'object' => [
            'id' => $this->user->profile->permalink('#follows/'.$other->id),
            'type' => 'Follow',
            'actor' => $this->user->profile->permalink(),
            'object' => $other->remote_url,
        ],
    ]))->handle();

    expect(Follower::whereProfileId($this->user->profile_id)->whereFollowingId($other->id)->exists())->toBeTrue();
});
