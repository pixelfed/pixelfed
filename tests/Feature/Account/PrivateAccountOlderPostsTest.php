<?php

use App\Models\Follower;
use App\Models\Hashtag;
use App\Models\Profile;
use App\Models\Status;
use App\Models\StatusHashtag;
use App\Models\User;
use App\Services\StatusService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Laravel\Passport\Passport;

uses(LazilyRefreshDatabase::class);

function makeOwnerPrivate(User $owner): void
{
    Passport::actingAs($owner, ['read', 'write']);

    test()->putJson('/api/v1.2/settings/privacy', ['is_private' => true])->assertOk();
}

beforeEach(function () {
    Redis::spy();
    Queue::fake();

    $this->viewer = User::factory()->create()->refresh();
    $this->owner = User::factory()->create()->refresh();
    $this->status = Status::factory()->create([
        'profile_id' => $this->owner->profile_id,
        'type' => 'photo',
        'scope' => 'public',
        'visibility' => 'public',
    ]);
    $tag = Hashtag::create(['name' => 'harbour', 'slug' => 'harbour']);
    StatusHashtag::create([
        'status_id' => $this->status->id,
        'hashtag_id' => $tag->id,
        'profile_id' => $this->owner->profile_id,
        'status_visibility' => 'public',
    ]);
    $this->tagUrl = '/api/v1.2/timelines/tag/harbour?_pe=1&only_media=0';
});

it('hides posts shared before the account went private', function () {
    makeOwnerPrivate($this->owner);
    Passport::actingAs($this->viewer, ['read']);
    $id = $this->status->id;

    $this->getJson("/api/v1.2/statuses/{$id}?_pe=1")->assertNotFound();
    $this->getJson("/api/v1/statuses/{$id}")->assertNotFound();
    $this->getJson("/api/v1/statuses/{$id}/context")->assertNotFound();
    $this->getJson("/api/v1.2/statuses/{$id}/comments")->assertNotFound();
    $this->getJson($this->tagUrl)->assertOk()->assertExactJson([]);
});

it('keeps showing them to followers', function () {
    Follower::create(['profile_id' => $this->viewer->profile_id, 'following_id' => $this->owner->profile_id]);
    makeOwnerPrivate($this->owner);
    Passport::actingAs($this->viewer, ['read']);
    $id = $this->status->id;

    $this->getJson("/api/v1.2/statuses/{$id}?_pe=1")->assertOk();
    $this->getJson("/api/v1.2/statuses/{$id}/comments")->assertOk();
    expect($this->getJson($this->tagUrl)->assertOk()->json('0.id'))->toBe((string) $id);
});

it('keeps showing them to their author', function () {
    makeOwnerPrivate($this->owner);
    Passport::actingAs($this->owner, ['read']);
    $id = $this->status->id;

    $this->getJson("/api/v1.2/statuses/{$id}?_pe=1")->assertOk();
    expect($this->getJson($this->tagUrl)->assertOk()->json('0.id'))->toBe((string) $id);
});

it('does not hide public posts from locked accounts on other servers', function () {
    $remote = Profile::factory()->create([
        'user_id' => null,
        'username' => '@mara@remote.example',
        'domain' => 'remote.example',
        'remote_url' => 'https://remote.example/users/mara',
        'is_private' => true,
    ]);
    $status = Status::factory()->create([
        'profile_id' => $remote->id,
        'type' => 'photo',
        'scope' => 'public',
        'visibility' => 'public',
        'uri' => 'https://remote.example/users/mara/statuses/1',
        'url' => 'https://remote.example/users/mara/statuses/1',
    ]);
    StatusService::del($status->id);
    Passport::actingAs($this->viewer, ['read']);

    $this->getJson("/api/v1.2/statuses/{$status->id}?_pe=1")->assertOk();
});
