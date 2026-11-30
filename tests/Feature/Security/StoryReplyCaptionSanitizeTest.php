<?php

use App\Models\Follower;
use App\Models\Status;
use App\Models\Story;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Laravel\Passport\Passport;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    config(['instance.stories.enabled' => true]);
    config(['instance.enable_cc' => false]);
    Queue::fake();
    Redis::spy();
    Cache::flush();
});

function storyXssPair(): array
{
    $author = User::factory()->create();
    $author->refresh();
    $viewer = User::factory()->create();
    $viewer->refresh();

    Follower::create([
        'profile_id' => $viewer->profile_id,
        'following_id' => $author->profile_id,
    ]);

    $story = new Story;
    $story->profile_id = $author->profile_id;
    $story->duration = 3;
    $story->type = 'photo';
    $story->mime = 'image/jpeg';
    $story->path = 'public/story/'.$author->profile_id.'/example.jpg';
    $story->local = true;
    $story->active = true;
    $story->can_reply = true;
    $story->can_react = true;
    $story->expires_at = now()->addHours(6);
    $story->save();

    return [$author, $viewer, $story];
}

it('strips markup from story replies sent through the v1.1 api', function () {
    [$author, $viewer, $story] = storyXssPair();

    Passport::actingAs($viewer, ['read', 'write']);

    $this->postJson('/api/v1.1/stories/comment', [
        'sid' => $story->id,
        'caption' => '<img src=x onerror=alert(1)>nice story',
    ])->assertOk();

    $status = Status::whereProfileId($viewer->profile_id)->whereType('story:reply')->firstOrFail();

    expect($status->caption)->toBe('nice story');
});

it('strips markup from story replies sent through the web api', function () {
    [$author, $viewer, $story] = storyXssPair();

    $this->actingAs($viewer)->postJson('/api/web/stories/v1/comment', [
        'sid' => $story->id,
        'caption' => '<svg onload=alert(1)>nice story',
    ])->assertOk();

    $status = Status::whereProfileId($viewer->profile_id)->whereType('story:reply')->firstOrFail();

    expect($status->caption)->toBe('nice story');
});

it('strips markup from story reactions', function () {
    [$author, $viewer, $story] = storyXssPair();

    $this->actingAs($viewer)->postJson('/api/web/stories/v1/react', [
        'sid' => $story->id,
        'reaction' => '<img src=x onerror=alert(1)>🔥',
    ])->assertOk();

    $status = Status::whereProfileId($viewer->profile_id)->whereType('story:reaction')->firstOrFail();

    expect($status->caption)->toBe('🔥')
        ->and(json_decode($status->entities, true)['reaction'])->toBe('🔥');
});
