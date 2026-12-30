<?php

use App\Jobs\ProfilePipeline\RecountPostCounts;
use App\Models\Profile;
use App\Models\Status;
use App\Models\User;
use App\Services\Account\AccountStatService;
use App\Services\AccountService;
use Illuminate\Bus\PendingBatch;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;

uses(LazilyRefreshDatabase::class);

function recountLocalProfile(int $statusCount, int $posts): Profile
{
    $user = User::factory()->create();
    $user->refresh();
    $profile = $user->profile;

    if ($posts > 0) {
        Status::factory()->count($posts)->create(['profile_id' => $profile->id, 'type' => 'photo']);
    }

    Profile::whereKey($profile->id)->update(['status_count' => $statusCount]);

    return $profile->fresh();
}

function recountRange(Profile ...$profiles): array
{
    $ids = collect($profiles)->map(fn (Profile $profile) => (int) $profile->id);

    return [$ids->min(), $ids->max()];
}

it('fixes drifted local counts in a range and leaves everything else alone', function () {
    $inflated = recountLocalProfile(9, 3);
    $correct = recountLocalProfile(2, 2);
    $empty = recountLocalProfile(4, 0);
    $deleting = recountLocalProfile(7, 1);
    Profile::whereKey($deleting->id)->update(['status' => 'delete']);
    $remote = Profile::factory()->remote()->create(['status_count' => 50]);

    AccountService::get($inflated->id, true);

    $result = AccountStatService::refreshLocalStatusCounts(...recountRange($inflated, $correct, $empty, $deleting, $remote));

    expect($result)->toBe(['scanned' => 3, 'changed' => 2])
        ->and((int) $inflated->fresh()->status_count)->toBe(3)
        ->and((int) $correct->fresh()->status_count)->toBe(2)
        ->and((int) $empty->fresh()->status_count)->toBe(0)
        ->and((int) $deleting->fresh()->status_count)->toBe(7)
        ->and((int) $remote->fresh()->status_count)->toBe(50)
        ->and(Cache::get(AccountService::CACHE_KEY.$inflated->id))->toBeNull();
});

it('reports drift without writing on a dry run', function () {
    $inflated = recountLocalProfile(9, 3);

    $result = AccountStatService::refreshLocalStatusCounts((int) $inflated->id, (int) $inflated->id, true);

    expect($result)->toBe(['scanned' => 1, 'changed' => 1])
        ->and((int) $inflated->fresh()->status_count)->toBe(9);
});

it('adds each job result to its batch totals', function () {
    $profile = recountLocalProfile(5, 2);

    [$first] = (new RecountPostCounts((int) $profile->id, (int) $profile->id))->withFakeBatch('recount-test');
    $first->handle();

    [$second] = (new RecountPostCounts((int) $profile->id, (int) $profile->id))->withFakeBatch('recount-test');
    $second->handle();

    expect(RecountPostCounts::totals('recount-test'))->toBe(['scanned' => 2, 'changed' => 1])
        ->and((int) $profile->fresh()->status_count)->toBe(2);
});

it('queues one batch of range jobs on the recount queue', function () {
    Bus::fake();

    foreach (range(1, 5) as $ignored) {
        recountLocalProfile(0, 0);
    }
    Profile::factory()->remote()->create();

    $this->artisan('admin:recount-posts', ['--size' => 2, '--force' => true])->assertSuccessful();

    Bus::assertBatched(fn (PendingBatch $batch) => $batch->queue() === RecountPostCounts::QUEUE
        && $batch->allowsFailures()
        && $batch->jobs->count() === 3
        && $batch->jobs->every(fn ($job) => $job instanceof RecountPostCounts && ! $job->dryRun));

    expect(Cache::get(RecountPostCounts::LAST_BATCH_KEY))->not->toBeNull();
});

it('says when no recount has been queued', function () {
    $this->artisan('admin:recount-posts', ['--status' => true])
        ->expectsOutput('No recount has been queued in the last 30 days.')
        ->assertSuccessful();
});
