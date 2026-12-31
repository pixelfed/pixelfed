<?php

use App\Models\Follower;
use App\Models\FollowRequest;
use App\Models\Notification;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\RelationshipService;
use App\Transformer\Api\NotificationTransformer;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use League\Fractal\Manager;
use League\Fractal\Resource\Item;
use League\Fractal\Serializer\ArraySerializer;

uses(LazilyRefreshDatabase::class);

/*
|--------------------------------------------------------------------------
| Follow notification relationship (pixelfed#8231)
|--------------------------------------------------------------------------
|
| The web UI seeds the notification follow button from the notification's
| relationship, which must describe recipient -> actor. The transformer
| reported actor -> recipient and the extended (_pe=1) Mastodon conversion
| dropped the field entirely, so the button always fell back to "Follow"
| after a refresh even when already following (or requested).
|
*/

function transformFollowNotification(Notification $n): array
{
    $fractal = new Manager;
    $fractal->setSerializer(new ArraySerializer);

    return $fractal->createData(new Item($n, new NotificationTransformer))->toArray();
}

function makeFollowNotification(User $recipient, User $actor): Notification
{
    $n = new Notification;
    $n->profile_id = $recipient->profile_id;
    $n->actor_id = $actor->profile_id;
    $n->action = 'follow';
    $n->item_id = $recipient->profile_id;
    $n->item_type = 'App\\Profile';
    $n->save();

    return $n;
}

it('reports following when the recipient already follows the actor', function () {
    $recipient = User::factory()->create();
    $recipient->refresh();
    $actor = User::factory()->create();
    $actor->refresh();

    Follower::create(['profile_id' => $actor->profile_id, 'following_id' => $recipient->profile_id]);
    Follower::create(['profile_id' => $recipient->profile_id, 'following_id' => $actor->profile_id]);

    $res = transformFollowNotification(makeFollowNotification($recipient, $actor));

    expect($res['relationship']['id'])->toBe((string) $actor->profile_id);
    expect($res['relationship']['following'])->toBeTrue();
    expect($res['relationship']['followed_by'])->toBeTrue();
    expect($res['relationship']['requested'])->toBeFalse();
});

it('reports requested when the recipient requested to follow the actor', function () {
    $recipient = User::factory()->create();
    $recipient->refresh();
    $actor = User::factory()->create();
    $actor->refresh();

    Follower::create(['profile_id' => $actor->profile_id, 'following_id' => $recipient->profile_id]);
    FollowRequest::create(['follower_id' => $recipient->profile_id, 'following_id' => $actor->profile_id]);
    RelationshipService::refresh($recipient->profile_id, $actor->profile_id);

    $res = transformFollowNotification(makeFollowNotification($recipient, $actor));

    expect($res['relationship']['id'])->toBe((string) $actor->profile_id);
    expect($res['relationship']['following'])->toBeFalse();
    expect($res['relationship']['requested'])->toBeTrue();
});

it('keeps the relationship only in the extended notification payload', function () {
    $recipient = User::factory()->create();
    $recipient->refresh();
    $actor = User::factory()->create();
    $actor->refresh();

    Follower::create(['profile_id' => $actor->profile_id, 'following_id' => $recipient->profile_id]);
    Follower::create(['profile_id' => $recipient->profile_id, 'following_id' => $actor->profile_id]);

    $res = transformFollowNotification(makeFollowNotification($recipient, $actor));

    $extended = NotificationService::toMastodon($res, true);
    expect($extended['relationship']['following'])->toBeTrue();

    $mastodon = NotificationService::toMastodon($res, false);
    expect(array_key_exists('relationship', $mastodon))->toBeFalse();
});
