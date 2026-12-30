<?php

use App\Jobs\DeletePipeline\DeleteRemoteProfilePipeline;
use App\Jobs\StatusPipeline\RemoteStatusDelete;
use App\Models\Poll;
use App\Models\Profile;
use App\Models\Status;
use App\Services\PollService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

uses(LazilyRefreshDatabase::class);

/*
|--------------------------------------------------------------------------
| Remote delete jobs must tolerate rows another job already removed
|--------------------------------------------------------------------------
|
| DeleteRemoteProfilePipeline queues a RemoteStatusDelete per status and then
| deletes the profile's polls straight away, so by the time a poll status is
| deleted its poll row is gone. Two Delete activities for the same actor can
| also run at once, so the profile row may vanish before the pipeline's last
| step. Neither case should fail the job.
|
*/

function remotePollStatus(Profile $profile): Status
{
    $status = Status::factory()->create([
        'profile_id' => $profile->id,
        'uri' => 'https://remote.example/status/'.$profile->id.'/poll',
        'type' => 'poll',
    ]);

    $poll = new Poll;
    $poll->story_id = null;
    $poll->status_id = $status->id;
    $poll->profile_id = $profile->id;
    $poll->poll_options = ['Yes', 'No'];
    $poll->cached_tallies = [0, 0];
    $poll->expires_at = now()->addDay();
    $poll->save();

    return $status;
}

it('returns no poll for a poll status whose poll row is gone', function () {
    $profile = Profile::factory()->remote()->create();
    $status = remotePollStatus($profile);
    Poll::whereStatusId($status->id)->delete();
    PollService::del($status->id);

    expect(PollService::get($status->id))->toBeNull();
});

it('deletes a remote poll status after its poll was removed', function () {
    $profile = Profile::factory()->remote()->create();
    $status = remotePollStatus($profile);
    Poll::whereProfileId($profile->id)->delete();

    (new RemoteStatusDelete($status))->handle();

    expect(Status::withTrashed()->find($status->id))->toBeNull();
});

it('finishes deleting a remote profile whose row was already removed', function () {
    Queue::fake();
    $profile = Profile::factory()->remote()->create();

    DB::table('profiles')->where('id', $profile->id)->delete();

    expect((new DeleteRemoteProfilePipeline($profile))->handle())->toBe(1);
});
