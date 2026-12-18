<?php

use App\Models\Profile;
use App\Services\ActorTypeService;
use App\Util\ActivityPub\Helpers;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Queue::fake();
    Bus::fake();
});

function atrSeedHosts(array $hosts): void
{
    $hosts[] = config('pixelfed.domain.app');

    foreach ($hosts as $host) {
        Cache::put(
            'helpers:url:public-ips:v2:'.hash('xxh128', $host),
            ['state' => Helpers::URL_OK, 'ips' => ['203.0.113.41']],
            3600
        );
    }

    Cache::put('instances:banned:domains', [], 1209600);
}

function atrGroupActor(string $actorId, string $preferredUsername): array
{
    return [
        '@context' => ['https://www.w3.org/ns/activitystreams', 'https://w3id.org/security/v1'],
        'id' => $actorId,
        'type' => 'Group',
        'inbox' => $actorId.'/inbox',
        'outbox' => $actorId.'/outbox',
        'followers' => $actorId.'/followers',
        'preferredUsername' => $preferredUsername,
        'name' => 'Photos',
        'summary' => '',
        'url' => $actorId,
        'manuallyApprovesFollowers' => false,
        'attributedTo' => $actorId.'/moderators',
        'publicKey' => [
            'id' => $actorId.'#main-key',
            'owner' => $actorId,
            'publicKeyPem' => "-----BEGIN PUBLIC KEY-----\nMIIBIjANBgkqh\n-----END PUBLIC KEY-----\n",
        ],
        'endpoints' => ['sharedInbox' => 'https://remote.example/f/inbox'],
    ];
}

function atrUnmarkedGroupProfile(string $actorId): Profile
{
    return Profile::factory()->create([
        'user_id' => null,
        'domain' => 'remote.example',
        'username' => '@photos@remote.example',
        'remote_url' => $actorId,
        'actor_type' => null,
    ]);
}

it('refetches an unmarked remote profile once and marks it as a group', function () {
    $actorId = 'https://remote.example/groups/77';
    $profile = atrUnmarkedGroupProfile($actorId);
    atrSeedHosts(['remote.example']);

    Http::fake([
        'remote.example/.well-known/webfinger*' => Http::response(
            ['subject' => 'acct:photos@remote.example'],
            200,
            ['Content-Type' => 'application/jrd+json']
        ),
        'remote.example/groups/77*' => Http::response(
            json_encode(atrGroupActor($actorId, 'photos')),
            200,
            ['Content-Type' => 'application/activity+json']
        ),
    ]);

    $result = ActorTypeService::ensure($profile);

    expect($result->id)->toBe($profile->id)
        ->and($result->actor_type)->toBe('Group')
        ->and($profile->fresh()->actor_type)->toBe('Group');

    $sent = Http::recorded()->count();
    ActorTypeService::ensure($profile->fresh());

    expect(Http::recorded()->count())->toBe($sent);
});

it('waits a day before trying again when the refetch fails', function () {
    $actorId = 'https://remote.example/groups/78';
    $profile = atrUnmarkedGroupProfile($actorId);
    atrSeedHosts(['remote.example']);

    Http::fake(['*' => Http::response('', 500)]);

    $result = ActorTypeService::ensure($profile);
    $sent = Http::recorded()->count();
    ActorTypeService::ensure($profile->fresh());

    expect($result->actor_type)->toBeNull()
        ->and($profile->fresh()->actor_type)->toBeNull()
        ->and(Http::recorded()->count())->toBe($sent);
});

it('leaves local and already marked profiles alone', function () {
    $local = Profile::factory()->create(['domain' => null, 'actor_type' => null]);
    $marked = Profile::factory()->create([
        'user_id' => null,
        'domain' => 'remote.example',
        'username' => '@someone@remote.example',
        'remote_url' => 'https://remote.example/users/someone',
        'actor_type' => 'Person',
    ]);

    Http::fake();

    ActorTypeService::ensure($local);
    ActorTypeService::ensure($marked);
    ActorTypeService::ensureMany([$local->id, $marked->id]);

    Http::assertNothingSent();
    expect($marked->fresh()->actor_type)->toBe('Person');
});
