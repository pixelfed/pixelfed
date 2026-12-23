<?php

use App\Models\Hashtag;
use App\Models\Status;
use App\Models\StatusHashtag;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Laravel\Passport\Passport;

uses(LazilyRefreshDatabase::class);

function tnsTagged(Hashtag $tag, bool $nsfw): Status
{
    $status = Status::factory()->create(['is_nsfw' => $nsfw]);

    StatusHashtag::create([
        'status_id' => $status->id,
        'hashtag_id' => $tag->id,
        'profile_id' => $status->profile_id,
        'status_visibility' => 'public',
    ]);

    return $status;
}

function tnsIds($response): array
{
    return collect($response->json())->pluck('id')->map(fn ($id) => (string) $id)->all();
}

beforeEach(function () {
    $this->tag = Hashtag::create(['name' => 'harbor', 'slug' => 'harbor']);
    $this->safe = tnsTagged($this->tag, false);
    $this->nsfw = tnsTagged($this->tag, true);

    $viewer = User::factory()->create();
    $viewer->refresh();
    Passport::actingAs($viewer, ['read']);
});

it('keeps sensitive posts by default', function () {
    $ids = tnsIds($this->getJson('/api/v1.2/timelines/tag/harbor?_pe=1&only_media=0')->assertOk());

    expect($ids)->toContain((string) $this->safe->id)
        ->and($ids)->toContain((string) $this->nsfw->id);
});

it('leaves sensitive posts out when asked', function () {
    $ids = tnsIds($this->getJson('/api/v1.2/timelines/tag/harbor?_pe=1&only_media=0&hide_sensitive=1')->assertOk());

    expect($ids)->toContain((string) $this->safe->id)
        ->and($ids)->not->toContain((string) $this->nsfw->id);
});

it('keeps the option in the next page link', function () {
    foreach (range(1, 3) as $n) {
        tnsTagged($this->tag, false);
    }

    $link = $this->getJson('/api/v1.2/timelines/tag/harbor?_pe=1&only_media=0&hide_sensitive=1&limit=2')
        ->assertOk()
        ->headers->get('Link');

    expect($link)->toContain('hide_sensitive=1');
});

it('leaves sensitive posts out of the public tag feed when asked', function () {
    config(['instance.discover.tags.is_public' => true]);

    $all = tnsIds($this->getJson('/api/v1.2/public/tags/harbor/statuses?only_media=0')->assertOk());
    $safe = tnsIds($this->getJson('/api/v1.2/public/tags/harbor/statuses?only_media=0&hide_sensitive=1')->assertOk());

    expect($all)->toContain((string) $this->nsfw->id)
        ->and($safe)->toContain((string) $this->safe->id)
        ->and($safe)->not->toContain((string) $this->nsfw->id);
});

it('rejects a value that is not a boolean', function () {
    $this->getJson('/api/v1.2/timelines/tag/harbor?_pe=1&hide_sensitive=maybe')->assertStatus(422);
});
