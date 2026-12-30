<?php

use App\Jobs\StatusPipeline\StatusFederationWaitPipeline;
use App\Models\Media;
use App\Models\Status;
use App\Models\User;
use App\Services\Federation\StatusFederationGate;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(LazilyRefreshDatabase::class);

function federationGateUnreadyStatus(): Status
{
    $user = User::factory()->create();
    $user->refresh();
    $status = Status::factory()->create(['profile_id' => $user->profile->id, 'type' => 'photo']);

    Media::create([
        'status_id' => $status->id,
        'profile_id' => $user->profile->id,
        'user_id' => $user->id,
        'media_path' => 'public/m/_v2/1/abc.jpeg',
        'mime' => 'image/jpeg',
        'size' => 12345,
        'order' => 1,
    ]);

    return $status;
}

it('queues a delayed wait job while media is still processing', function () {
    Queue::fake();
    $status = federationGateUnreadyStatus();

    StatusFederationGate::deliver($status);

    Queue::assertPushed(
        StatusFederationWaitPipeline::class,
        fn (StatusFederationWaitPipeline $job) => $job->statusId() === (int) $status->id
            && $job->check() === 0
            && $job->delay !== null
    );
});

it('queues the next check with a delay when media is still not ready', function () {
    Queue::fake();
    $status = federationGateUnreadyStatus();

    (new StatusFederationWaitPipeline((int) $status->id, now()->timestamp))->handle();

    Queue::assertPushed(
        StatusFederationWaitPipeline::class,
        fn (StatusFederationWaitPipeline $job) => $job->check() === 1 && $job->delay !== null
    );
});

it('waits longer on each check up to the last step', function () {
    expect(StatusFederationWaitPipeline::delayFor(0))->toBe(2)
        ->and(StatusFederationWaitPipeline::delayFor(1))->toBe(3)
        ->and(StatusFederationWaitPipeline::delayFor(6))->toBe(60)
        ->and(StatusFederationWaitPipeline::delayFor(40))->toBe(60);
});
