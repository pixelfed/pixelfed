<?php

use App\Models\Follower;
use App\Models\FollowRequest;
use App\Models\Profile;
use App\Models\User;
use App\Services\FollowerService;
use App\Services\StarterKitFollowService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\Passport;

uses(LazilyRefreshDatabase::class);

/*
|--------------------------------------------------------------------------
| Cancelling a follow request to a remote account
|--------------------------------------------------------------------------
|
| The remote server already received our Follow, so it needs an Undo. The
| request was never a follow, so no follow count may change.
*/

it('sends an Undo and keeps the follow counts', function (Closure $cancel) {
    config(['federation.activitypub.remoteFollow' => true]);
    Http::fake();

    $user = User::factory()->create();
    $user->refresh();
    $actor = $user->profile;

    Follower::create([
        'profile_id' => $actor->id,
        'following_id' => Profile::factory()->create()->id,
    ]);
    $actor->update(['following_count' => 1]);

    $target = Profile::factory()->remote()->create([
        'domain' => 'remote.example',
        'remote_url' => 'https://remote.example/users/sam',
        'inbox_url' => 'https://remote.example/users/sam/inbox',
        'followers_count' => 5,
    ])->fresh();
    FollowRequest::create(['follower_id' => $actor->id, 'following_id' => $target->id]);

    Cache::put(FollowerService::FOLLOWING_SYNC_KEY.$actor->id, 1, 3600);
    Cache::put(FollowerService::FOLLOWERS_SYNC_KEY.$target->id, 1, 3600);
    Cache::put('helpers:url:public-ips:v2:'.hash('xxh128', 'remote.example'), ['state' => 'ok', 'ips' => ['203.0.113.40']], 3600);
    Cache::put('instances:banned:domains', [], 3600);

    // Deliveries are skipped outside production.
    $env = app()['env'];
    app()['env'] = 'production';

    try {
        $cancel($this, $user, $target);
    } finally {
        app()['env'] = $env;
    }

    expect(FollowRequest::whereFollowerId($actor->id)->whereFollowingId($target->id)->exists())->toBeFalse()
        ->and($actor->fresh()->following_count)->toBe(1)
        ->and($target->fresh()->followers_count)->toBe(5);

    Http::assertSent(fn (Request $request) => $request->url() === 'https://remote.example/users/sam/inbox'
        && $request['type'] === 'Undo'
        && $request['object']['type'] === 'Follow'
        && $request['object']['object'] === $target->permalink());
})->with([
    'unfollow API' => [function ($test, User $user, Profile $target) {
        Passport::actingAs($user, ['follow']);
        $test->postJson("/api/v1/accounts/{$target->id}/unfollow")->assertOk()->assertJsonFragment(['requested' => false]);
    }],
    'starter kit' => [fn ($test, User $user, Profile $target) => StarterKitFollowService::unfollow($user->profile, $target)],
]);
