<?php

use App\Models\Hashtag;
use App\Models\Profile;
use App\Models\Status;
use App\Models\StatusHashtag;
use App\Models\User;
use App\Models\UserFilter;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Laravel\Passport\Passport;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Redis::spy();
    Queue::fake();

    $this->viewer = User::factory()->create()->refresh();
    $this->owner = User::factory()->create()->refresh();
    $this->status = blockedViewerPost($this->owner);
});

function blockedViewerPost(User $user): Status
{
    return Status::factory()->create([
        'profile_id' => $user->profile_id,
        'type' => 'photo',
        'scope' => 'public',
        'visibility' => 'public',
    ]);
}

function blockedViewerBlock(User $blocker, User $blocked): UserFilter
{
    return UserFilter::create([
        'user_id' => $blocker->profile_id,
        'filterable_id' => $blocked->profile_id,
        'filterable_type' => Profile::class,
        'filter_type' => 'block',
    ]);
}

function blockedViewerIds(mixed $rows): array
{
    return collect($rows)->pluck('id')->map(fn ($id) => (string) $id)->all();
}

it('shows posts to someone who is not blocked', function () {
    Passport::actingAs($this->viewer, ['read']);
    $id = (string) $this->status->id;

    $profile = $this->getJson("/api/v1.2/profiles/{$this->owner->username}")->assertOk();
    expect($profile->json('can_view_posts'))->toBeTrue();
    expect(blockedViewerIds($this->getJson("/api/v1.2/accounts/{$this->owner->profile_id}/statuses?_pe=1")->assertOk()->json()))->toContain($id);
    $this->getJson("/api/v1.2/statuses/{$id}?_pe=1")->assertOk();
    $this->getJson("/api/v1.2/statuses/{$id}/comments")->assertOk();
});

it('hides the posts on the profile from someone who is blocked', function () {
    blockedViewerBlock($this->owner, $this->viewer);
    Passport::actingAs($this->viewer, ['read']);

    $profile = $this->getJson("/api/v1.2/profiles/{$this->owner->username}")->assertOk();
    expect($profile->json('can_view_posts'))->toBeFalse();
    expect($profile->json('posts'))->toBe([]);
    expect($profile->json('pinned'))->toBe([]);

    $this->getJson("/api/v1.2/accounts/{$this->owner->profile_id}/statuses?_pe=1")->assertOk()->assertExactJson([]);
    $this->getJson("/api/v1/accounts/{$this->owner->profile_id}/statuses")->assertOk()->assertExactJson([]);
    expect($this->getJson("/api/v1.2/profiles/{$this->owner->username}/details")->assertOk()->json('last_post_at'))->toBeNull();
});

it('hides a single post and its comments from someone who is blocked', function () {
    blockedViewerBlock($this->owner, $this->viewer);
    Passport::actingAs($this->viewer, ['read']);
    $id = $this->status->id;

    $this->getJson("/api/v1.2/statuses/{$id}?_pe=1")->assertNotFound();
    $this->getJson("/api/v1/statuses/{$id}")->assertNotFound();
    $this->getJson("/api/v1/statuses/{$id}/context")->assertNotFound();
    $this->getJson("/api/v1.2/statuses/{$id}/comments")->assertNotFound();
});

it('keeps posts out of hashtag pages for someone who is blocked', function () {
    $tag = Hashtag::create(['name' => 'harbour', 'slug' => 'harbour']);
    StatusHashtag::create([
        'status_id' => $this->status->id,
        'hashtag_id' => $tag->id,
        'profile_id' => $this->owner->profile_id,
        'status_visibility' => 'public',
    ]);
    $url = '/api/v1.2/timelines/tag/harbour?_pe=1&only_media=0';
    Passport::actingAs($this->viewer, ['read']);

    expect(blockedViewerIds($this->getJson($url)->assertOk()->json()))->toBe([(string) $this->status->id]);

    blockedViewerBlock($this->owner, $this->viewer);

    $this->getJson($url)->assertOk()->assertExactJson([]);
});

it('shows posts again after an unblock', function () {
    $block = blockedViewerBlock($this->owner, $this->viewer);
    Passport::actingAs($this->viewer, ['read']);
    $url = "/api/v1.2/statuses/{$this->status->id}?_pe=1";

    $this->getJson($url)->assertNotFound();
    $block->delete();
    $this->getJson($url)->assertOk();
});

it('does not hide the blocked person from the person who blocked them', function () {
    $theirs = blockedViewerPost($this->viewer);
    blockedViewerBlock($this->owner, $this->viewer);
    Passport::actingAs($this->owner, ['read']);

    $this->getJson("/api/v1.2/statuses/{$theirs->id}?_pe=1")->assertOk();
});
