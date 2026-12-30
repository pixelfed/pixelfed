<?php

use App\Models\Group;
use App\Models\Profile;
use App\Models\RemoteVideoChannel;
use App\Models\User;
use App\Services\Groups\GroupFederationService;
use App\Services\RemoteVideos\RemoteVideoChannelService;
use App\Services\SearchApiV2Service;
use App\Util\ActivityPub\KeyPair;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Redis;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Redis::flushdb();
    config([
        'groups.enabled' => true,
        'groups.federation' => true,
        'federation.activitypub.enabled' => true,
    ]);

    static $pair = null;
    $pair ??= KeyPair::create();
    KeyPair::generateUsing(fn () => $pair);
});

afterEach(function () {
    KeyPair::generateUsing(null);
    Redis::flushdb();
});

function rgcdPixelfedGroupActor(): array
{
    $owner = User::factory()->create();
    $owner->refresh();

    $group = new Group;
    $group->profile_id = $owner->profile_id;
    $group->name = 'Film Shooters';
    $group->slug = 'film_shooters';
    $group->local = true;
    $group->is_private = false;
    $group->local_only = false;
    $group->activitypub = true;
    $group->discoverable = true;
    $group->save();

    return GroupFederationService::actor($group->fresh());
}

function rgcdPeerTubeChannel(): array
{
    return [
        '@context' => ['https://www.w3.org/ns/activitystreams', 'https://w3id.org/security/v1', ['pt' => 'https://joinpeertube.org/ns#']],
        'id' => 'https://tube.example/video-channels/cats',
        'type' => 'Group',
        'preferredUsername' => 'cats',
        'inbox' => 'https://tube.example/video-channels/cats/inbox',
        'playlists' => 'https://tube.example/video-channels/cats/playlists',
        'postingRestrictedToMods' => true,
        'attributedTo' => [['type' => 'Person', 'id' => 'https://tube.example/accounts/ann']],
    ];
}

it('does not mistake a Pixelfed group for a video channel', function () {
    $actor = rgcdPixelfedGroupActor();

    expect(RemoteVideoChannelService::looksLikeChannel($actor))->toBeFalse()
        ->and(RemoteVideoChannelService::isCommunity($actor))->toBeTrue()
        ->and(SearchApiV2Service::resolvedKind($actor))->toBeNull();
});

it('still recognises PeerTube channels, with or without playlists', function () {
    $channel = rgcdPeerTubeChannel();
    $bare = $channel;
    unset($bare['playlists']);

    expect(RemoteVideoChannelService::looksLikeChannel($channel))->toBeTrue()
        ->and(RemoteVideoChannelService::looksLikeChannel($bare))->toBeTrue()
        ->and(RemoteVideoChannelService::isCommunity($channel))->toBeFalse();
});

it('does not treat a Lemmy community as a video channel', function () {
    $community = [
        '@context' => ['https://join-lemmy.org/context.json', 'https://www.w3.org/ns/activitystreams'],
        'id' => 'https://lemmy.example/c/pics',
        'type' => 'Group',
        'attributedTo' => 'https://lemmy.example/c/pics/moderators',
        'postingRestrictedToMods' => false,
    ];

    expect(RemoteVideoChannelService::looksLikeChannel($community))->toBeFalse();
});

it('drops a channel row that was saved for a group by mistake', function () {
    $actor = rgcdPixelfedGroupActor();
    $profile = Profile::factory()->create([
        'user_id' => null,
        'domain' => 'groups.example',
        'username' => '@film_shooters@groups.example',
        'remote_url' => 'https://groups.example/groups/1235',
    ]);
    RemoteVideoChannel::query()->create([
        'profile_id' => $profile->id,
        'owner_url' => 'https://groups.example/groups/1235/moderators',
        'provider' => 'peertube',
    ]);

    expect(RemoteVideoChannelService::isChannel($profile->id))->toBeTrue();

    RemoteVideoChannelService::sync($profile, $actor);

    expect(RemoteVideoChannel::query()->where('profile_id', $profile->id)->exists())->toBeFalse()
        ->and(RemoteVideoChannelService::isChannel($profile->id))->toBeFalse();
});

it('keeps the channel row of a real PeerTube channel', function () {
    $profile = Profile::factory()->create([
        'user_id' => null,
        'domain' => 'tube.example',
        'username' => '@cats@tube.example',
        'remote_url' => 'https://tube.example/video-channels/cats',
    ]);

    RemoteVideoChannelService::sync($profile, rgcdPeerTubeChannel());

    expect(RemoteVideoChannel::query()->where('profile_id', $profile->id)->exists())->toBeTrue();
});
