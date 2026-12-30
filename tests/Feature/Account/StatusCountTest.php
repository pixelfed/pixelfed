<?php

use App\Jobs\ProfilePipeline\RefreshPostCount;
use App\Jobs\StatusPipeline\StatusDelete;
use App\Jobs\StatusPipeline\StatusEntityLexer;
use App\Models\Profile;
use App\Models\Status;
use App\Models\User;
use App\Services\Account\AccountStatService;
use App\Services\AccountService;
use App\Services\StatusArchiveService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;

uses(LazilyRefreshDatabase::class);

function statusCountProfile(): Profile
{
    $user = User::factory()->create();
    $user->refresh();

    return $user->profile;
}

it('counts a post once when the lexer runs more than once', function () {
    Queue::fake();
    $profile = statusCountProfile();
    $status = Status::factory()->create(['profile_id' => $profile->id, 'type' => 'photo']);

    (new StatusEntityLexer($status))->handle();
    (new StatusEntityLexer($status))->handle();
    (new StatusEntityLexer($status))->handle();

    Queue::assertPushed(RefreshPostCount::class, 1);

    (new RefreshPostCount($profile->id))->handle();
    (new RefreshPostCount($profile->id))->handle();

    expect((int) $profile->fresh()->status_count)->toBe(1);
});

it('merges a burst of recounts into one delayed job per profile', function () {
    Queue::fake();
    $first = statusCountProfile();
    $second = statusCountProfile();

    foreach (range(1, 5) as $ignored) {
        AccountStatService::queueStatusCount($first->id);
    }
    AccountStatService::queueStatusCount($second->id);

    Queue::assertPushed(RefreshPostCount::class, 2);
    Queue::assertPushed(RefreshPostCount::class, fn (RefreshPostCount $job) => $job->profileId === (int) $first->id && $job->delay !== null);
});

it('skips the recount for an account being deleted', function () {
    Queue::fake();
    $profile = statusCountProfile();
    $profile->status = 'delete';
    $profile->save();
    $status = Status::factory()->create(['profile_id' => $profile->id, 'type' => 'photo']);

    (new StatusDelete($status))->handle();

    Queue::assertNotPushed(RefreshPostCount::class);
});

it('counts only posts that show on the profile', function () {
    $profile = statusCountProfile();
    $post = Status::factory()->create(['profile_id' => $profile->id, 'type' => 'photo']);
    Status::factory()->create(['profile_id' => $profile->id, 'type' => 'video', 'scope' => 'unlisted', 'visibility' => 'unlisted']);
    Status::factory()->create(['profile_id' => $profile->id, 'type' => 'photo', 'scope' => 'private', 'visibility' => 'private']);
    Status::factory()->create(['profile_id' => $profile->id, 'type' => 'photo', 'in_reply_to_id' => $post->id]);
    Status::factory()->create(['profile_id' => $profile->id, 'type' => 'photo', 'reblog_of_id' => $post->id]);
    Status::factory()->create(['profile_id' => $profile->id, 'type' => 'photo', 'scope' => 'archived', 'visibility' => 'draft']);
    Status::factory()->create(['profile_id' => $profile->id, 'type' => 'photo', 'scope' => 'group', 'visibility' => 'group']);
    Status::factory()->create(['profile_id' => $profile->id, 'type' => 'text']);

    expect(AccountStatService::refreshStatusCount($profile->id))->toBe(3);
    expect((int) $profile->fresh()->status_count)->toBe(3);
});

it('fixes an inflated count and clears the cached account', function () {
    $profile = statusCountProfile();
    Status::factory()->count(2)->create(['profile_id' => $profile->id, 'type' => 'photo']);
    $profile->status_count = 6;
    $profile->saveQuietly();

    AccountService::get($profile->id, true);
    expect(Cache::get(AccountService::CACHE_KEY.$profile->id))->not->toBeNull();

    AccountStatService::refreshStatusCount($profile->id);

    expect((int) $profile->fresh()->status_count)->toBe(2);
    expect(Cache::get(AccountService::CACHE_KEY.$profile->id))->toBeNull();
});

it('updates the count every time a post is archived or unarchived', function () {
    $profile = statusCountProfile();
    $status = Status::factory()->create(['profile_id' => $profile->id, 'type' => 'photo']);
    Status::factory()->create(['profile_id' => $profile->id, 'type' => 'photo']);
    AccountStatService::refreshStatusCount($profile->id);

    StatusArchiveService::archive($status);
    expect((int) $profile->fresh()->status_count)->toBe(1);

    StatusArchiveService::unarchive($status->fresh());
    expect((int) $profile->fresh()->status_count)->toBe(2);

    StatusArchiveService::archive($status->fresh());
    expect((int) $profile->fresh()->status_count)->toBe(1);
});
