<?php

use App\Jobs\StatusPipeline\StatusRemoteUpdatePipeline;
use App\Models\Status;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Redis;

uses(LazilyRefreshDatabase::class);

/*
|--------------------------------------------------------------------------
| Remote-update commentsEnabled
|--------------------------------------------------------------------------
|
| commentsEnabled is read when a remote status is first stored, but the
| Update pipeline ignored it, so an author toggling comments on the origin
| server never changed comments_disabled here. An Update carrying the
| property must apply it; one without it must leave the value untouched.
|
*/

beforeEach(function () {
    Redis::spy();
});

function commentsEnabledRemoteStatus(bool $commentsDisabled): Status
{
    $user = User::factory()->create();
    $user->refresh();

    $objectUrl = 'https://remote.example/users/bob/statuses/'.uniqid();

    return Status::factory()->create([
        'profile_id' => $user->profile_id,
        'type' => 'photo',
        'scope' => 'public',
        'visibility' => 'public',
        'local' => false,
        'uri' => $objectUrl,
        'object_url' => $objectUrl,
        'comments_disabled' => $commentsDisabled,
    ]);
}

function deliverCommentsUpdate(Status $status, array $extra): Status
{
    (new StatusRemoteUpdatePipeline(array_merge([
        'id' => $status->object_url,
        'type' => 'Update',
        'content' => 'edited caption',
    ], $extra)))->handle();

    return $status->fresh();
}

it('re-enables comments when an Update carries commentsEnabled true', function () {
    $status = commentsEnabledRemoteStatus(true);

    expect((bool) deliverCommentsUpdate($status, ['commentsEnabled' => true])->comments_disabled)->toBeFalse();
});

it('disables comments when an Update carries commentsEnabled false', function () {
    $status = commentsEnabledRemoteStatus(false);

    expect((bool) deliverCommentsUpdate($status, ['commentsEnabled' => false])->comments_disabled)->toBeTrue();
});

it('leaves comments_disabled untouched when an Update omits commentsEnabled', function () {
    $status = commentsEnabledRemoteStatus(true);

    expect((bool) deliverCommentsUpdate($status, [])->comments_disabled)->toBeTrue();
});
