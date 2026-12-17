<?php

use App\Models\Profile;
use App\Models\Story;
use App\Services\StoryIndexService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Redis;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    config(['instance.stories.enabled' => true]);
    $this->index = app(StoryIndexService::class);
    $this->author = Profile::factory()->create(['user_id' => null, 'domain' => 'remote.example']);
});

afterEach(function () {
    Redis::del("story:by_author:{$this->author->id}", "story:repair:{$this->author->id}");
    Redis::srem('story:active_authors', (string) $this->author->id);
});

function healStory(Profile $author, bool $canReply = true): Story
{
    $story = new Story;
    $story->profile_id = $author->id;
    $story->type = 'photo';
    $story->duration = 3;
    $story->path = 'public/story/'.uniqid().'.jpg';
    $story->local = true;
    $story->active = true;
    $story->public = false;
    $story->view_count = 0;
    $story->can_reply = $canReply;
    $story->created_at = now()->subMinutes(5);
    $story->expires_at = now()->addHours(23);
    $story->save();

    return $story;
}

it('keeps each story reply setting when rebuilding the index', function () {
    $open = healStory($this->author);
    $closed = healStory($this->author, false);

    $result = $this->index->rebuildIndex();

    expect($result['stats']['errors'])->toBe(0);
    expect(Redis::hget("story:{$open->id}", 'can_reply'))->toBe('1');
    expect(Redis::hget("story:{$closed->id}", 'can_reply'))->toBe('0');
});

it('repairs an author whose story list was evicted when it is read', function () {
    $first = healStory($this->author);
    $second = healStory($this->author);
    $this->index->indexStory($first);
    $this->index->indexStory($second);

    Redis::del("story:by_author:{$this->author->id}");

    expect($this->index->activeStoryIds($this->author->id))->toHaveCount(2);
    expect($this->index->latestStoryId($this->author->id))->not->toBeNull();
});

it('repairs a given author at most once a minute from reads', function () {
    $story = healStory($this->author);
    $this->index->indexStory($story);

    Redis::del("story:by_author:{$this->author->id}");
    expect($this->index->activeStoryIds($this->author->id))->toHaveCount(1);

    Redis::del("story:by_author:{$this->author->id}");
    expect($this->index->activeStoryIds($this->author->id))->toBe([]);

    Redis::del("story:repair:{$this->author->id}");
    expect($this->index->activeStoryIds($this->author->id))->toHaveCount(1);
});

it('puts evicted stories back and corrects reply settings when reconciling', function () {
    $evicted = healStory($this->author);
    $drifted = healStory($this->author);
    $this->index->indexStory($evicted);
    $this->index->indexStory($drifted);

    Redis::del("story:{$evicted->id}");
    Redis::hset("story:{$drifted->id}", 'can_reply', '0');

    $stats = $this->index->reconcile();

    expect($stats['authors'])->toBeGreaterThanOrEqual(1);
    expect(Redis::hget("story:{$evicted->id}", 'id'))->toBe((string) $evicted->id);
    expect(Redis::hget("story:{$drifted->id}", 'can_reply'))->toBe('1');
});

it('drops authors with no live stories when reconciling', function () {
    $quiet = Profile::factory()->create(['user_id' => null, 'domain' => 'remote.example']);
    Redis::sadd('story:active_authors', (string) $quiet->id);

    $this->index->reconcile();

    expect((bool) Redis::sismember('story:active_authors', (string) $quiet->id))->toBeFalse();
});

it('runs the repair command', function () {
    $story = healStory($this->author);
    $this->index->indexStory($story);
    Redis::del("story:by_author:{$this->author->id}");

    $this->artisan('story:repair-index')->assertSuccessful();

    expect(Redis::zscore("story:by_author:{$this->author->id}", (string) $story->id))->not->toBeNull()->not->toBeFalse();
});
