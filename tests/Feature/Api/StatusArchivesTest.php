<?php

use App\Models\Status;
use App\Models\StatusArchived;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Redis;
use Laravel\Passport\Passport;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Redis::flushdb();
    config(['instance.enable_cc' => false]);
});

function archiveSpecUser(): User
{
    $user = User::factory()->create();
    $user->refresh();

    return $user;
}

function archiveSpecPost(User $user, string $scope = 'public', array $attrs = []): Status
{
    return Status::factory()->create(array_merge([
        'profile_id' => $user->profile_id,
        'type' => 'photo',
        'scope' => $scope,
        'visibility' => $scope,
    ], $attrs));
}

it('archives your own post and unpins it', function () {
    $user = archiveSpecUser();
    $post = archiveSpecPost($user, 'public', ['pinned_order' => 1]);
    Passport::actingAs($user, ['read', 'write']);

    $this->postJson("/api/v1.2/statuses/{$post->id}/archive")
        ->assertOk()
        ->assertJsonPath('id', (string) $post->id)
        ->assertJsonPath('visibility', 'archived')
        ->assertJsonPath('pinned', false);

    $post->refresh();

    expect($post->scope)->toBe('archived');
    expect($post->pinned_order)->toBeNull();
    expect(StatusArchived::whereStatusId($post->id)->value('original_scope'))->toBe('public');
});

it('does not archive replies, shares or other people\'s posts', function () {
    $user = archiveSpecUser();
    $other = archiveSpecUser();
    $theirs = archiveSpecPost($other);
    $parent = archiveSpecPost($user);
    $reply = archiveSpecPost($user, 'public', ['in_reply_to_id' => $parent->id, 'type' => 'reply']);
    Passport::actingAs($user, ['read', 'write']);

    $this->postJson("/api/v1.2/statuses/{$theirs->id}/archive")->assertNotFound();
    $this->postJson("/api/v1.2/statuses/{$reply->id}/archive")->assertNotFound();

    expect($theirs->fresh()->scope)->toBe('public');
    expect($reply->fresh()->scope)->toBe('public');
});

it('lists only your archived posts, newest first, with a next link', function () {
    $user = archiveSpecUser();
    $other = archiveSpecUser();
    Passport::actingAs($user, ['read', 'write']);

    $posts = collect(range(1, 3))->map(fn () => archiveSpecPost($user));
    $posts->each(fn (Status $post) => $this->postJson("/api/v1.2/statuses/{$post->id}/archive")->assertOk());
    archiveSpecPost($user);
    archiveSpecPost($other, 'archived');

    $res = $this->getJson('/api/v1.2/archives?limit=2')->assertOk();

    expect(collect($res->json())->pluck('id')->all())->toBe([(string) $posts[2]->id, (string) $posts[1]->id]);
    expect($res->json('0.visibility'))->toBe('archived');
    expect($res->json('0.archived_at'))->not->toBeNull();
    expect($res->headers->get('Link'))->toContain('max_id='.$posts[1]->id);

    $rest = $this->getJson('/api/v1.2/archives?limit=2&max_id='.$posts[1]->id)->assertOk();

    expect(collect($rest->json())->pluck('id')->all())->toBe([(string) $posts[0]->id]);
    expect($rest->headers->get('Link'))->toBeNull();
});

it('unarchives a post back to its old visibility', function () {
    $user = archiveSpecUser();
    $post = archiveSpecPost($user, 'unlisted');
    Passport::actingAs($user, ['read', 'write']);

    $this->postJson("/api/v1.2/statuses/{$post->id}/archive")->assertOk();

    $this->postJson("/api/v1.2/statuses/{$post->id}/unarchive")
        ->assertOk()
        ->assertJsonPath('id', (string) $post->id)
        ->assertJsonPath('visibility', 'unlisted');

    expect($post->fresh()->scope)->toBe('unlisted');
    expect(StatusArchived::whereStatusId($post->id)->exists())->toBeFalse();
});

it('shows an archived post to its owner only', function () {
    $user = archiveSpecUser();
    $other = archiveSpecUser();
    $post = archiveSpecPost($user);
    Passport::actingAs($user, ['read', 'write']);

    $this->postJson("/api/v1.2/statuses/{$post->id}/archive")->assertOk();

    $this->getJson("/api/v1.2/statuses/{$post->id}?_pe=1")
        ->assertOk()
        ->assertJsonPath('visibility', 'archived');

    Passport::actingAs($other, ['read', 'write']);

    $this->getJson("/api/v1.2/statuses/{$post->id}?_pe=1")->assertNotFound();
    $this->getJson('/api/v1.2/archives')->assertOk()->assertExactJson([]);
});

it('locks an archived post against edits and comments', function () {
    $user = archiveSpecUser();
    $post = archiveSpecPost($user);
    Passport::actingAs($user, ['read', 'write']);

    $this->postJson("/api/v1.2/statuses/{$post->id}/archive")->assertOk();

    $this->putJson("/api/v1/statuses/{$post->id}", ['status' => 'Changed'])->assertForbidden();
    $this->postJson('/api/v1/statuses', ['status' => 'Hello', 'in_reply_to_id' => $post->id])->assertStatus(422);

    expect(Status::whereInReplyToId($post->id)->exists())->toBeFalse();
});
