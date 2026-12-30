<?php

use App\Models\Follower;
use App\Models\Profile;
use App\Models\Story;
use App\Models\User;
use App\Services\StoryIndexService;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Redis;
use Laravel\Passport\Passport;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Redis::flushdb();
    config(['instance.stories.enabled' => true, 'instance.enable_cc' => false, 'instance.restricted.enabled' => false]);
});

afterEach(function () {
    Redis::flushdb();
});

function ringUser(): User
{
    $user = User::factory()->create();
    $user->refresh();

    return $user;
}

function ringStory(Profile $author, ?CarbonInterface $expires = null): Story
{
    $story = new Story;
    $story->profile_id = $author->id;
    $story->type = 'photo';
    $story->duration = 7;
    $story->path = 'public/story/'.uniqid().'.jpg';
    $story->local = true;
    $story->active = true;
    $story->public = false;
    $story->can_reply = true;
    $story->can_react = true;
    $story->view_count = 0;
    $story->expires_at = $expires ?? now()->addHours(20);
    $story->save();
    $story->refresh();

    app(StoryIndexService::class)->indexStory($story);

    return $story;
}

function ringFollow(User $follower, User $author): void
{
    $follow = new Follower;
    $follow->profile_id = $follower->profile_id;
    $follow->following_id = $author->profile_id;
    $follow->save();
}

it('tells followers how many stories are live and that they are new', function () {
    $author = ringUser();
    $viewer = ringUser();
    ringFollow($viewer, $author);
    ringStory($author->profile);
    ringStory($author->profile);

    Passport::actingAs($viewer, ['read']);

    $this->getJson('/api/v1.2/profiles/'.$author->username)
        ->assertOk()
        ->assertJsonPath('story.count', 2)
        ->assertJsonPath('story.seen', false);
});

it('marks the ring seen once every live story was watched', function () {
    $author = ringUser();
    $viewer = ringUser();
    ringFollow($viewer, $author);
    $first = ringStory($author->profile);
    $second = ringStory($author->profile);
    $index = app(StoryIndexService::class);

    Passport::actingAs($viewer, ['read']);

    $index->markSeen((int) $viewer->profile_id, (int) $author->profile_id, (int) $first->id, $first->created_at);
    $this->getJson('/api/v1.2/profiles/'.$author->username)->assertJsonPath('story.seen', false);

    $index->markSeen((int) $viewer->profile_id, (int) $author->profile_id, (int) $second->id, $second->created_at);
    $this->getJson('/api/v1.2/profiles/'.$author->username)->assertJsonPath('story.seen', true);
});

it('shows your own live stories on your profile', function () {
    $author = ringUser();
    ringStory($author->profile);

    Passport::actingAs($author, ['read']);

    $this->getJson('/api/v1.2/profiles/'.$author->username)
        ->assertOk()
        ->assertJsonPath('story.count', 1)
        ->assertJsonPath('story.seen', true);
});

it('leaves the story out for people who do not follow and for guests', function () {
    $author = ringUser();
    $stranger = ringUser();
    ringStory($author->profile);

    $this->getJson('/api/v1.2/profiles/'.$author->username)
        ->assertOk()
        ->assertJsonPath('story', null);

    Passport::actingAs($stranger, ['read']);

    $this->getJson('/api/v1.2/profiles/'.$author->username)
        ->assertOk()
        ->assertJsonPath('story', null);
});

it('leaves the story out when nothing is live or stories are off', function () {
    $author = ringUser();
    $viewer = ringUser();
    ringFollow($viewer, $author);

    Passport::actingAs($viewer, ['read']);

    $this->getJson('/api/v1.2/profiles/'.$author->username)->assertJsonPath('story', null);

    ringStory($author->profile);
    config(['instance.stories.enabled' => false]);

    $this->getJson('/api/v1.2/profiles/'.$author->username)->assertJsonPath('story', null);
});
