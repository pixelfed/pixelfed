<?php

use App\Models\ActorKey;
use App\Models\GatedComment;
use App\Models\User;
use App\Services\ActorKeyService;
use App\Services\Federation\GatedProofService;
use App\Util\ActivityPub\Helpers;
use App\Util\ActivityPub\Signatures\SignatureAlgorithm;
use App\Util\ActivityPub\Signatures\SignatureException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

require_once dirname(__DIR__, 2).'/Support/GatedSample.php';

uses(TestCase::class, LazilyRefreshDatabase::class);

beforeEach(function () {
    Redis::spy();
    Queue::fake();
    Http::preventStrayRequests();
    config(['federation.activitypub.http_signatures.generate_keys' => true]);
});

it('verifies both independently signed FEP-3a95 examples and rejects changed fields and withdrawn keys', function () {
    $bob = gatedProofBob();
    ActorKeyService::syncRemote($bob, gatedProofActor());
    $signed = gatedProofSample();

    expect(GatedProofService::verify($signed, $bob))->toBeTrue()
        ->and(GatedProofService::verify(gatedProofSample(2), $bob))->toBeTrue()
        ->and(GatedProofService::verify(array_reverse($signed, true), $bob))->toBeTrue();

    foreach ([
        'to' => $signed['to'][0],
        'content' => '<p>Changed</p>',
        'commentRevision' => 2,
        'inReplyTo' => $signed['id'],
        'replyAuthorization' => 'https://pixelfed.example/stamps/1',
        'proof.proofValue' => 'z'.str_repeat('1', 64),
        'proof.verificationMethod' => 'https://other.example/users/someone#ed25519-key',
        'proof.proofPurpose' => 'authentication',
        'proof.@context' => array_reverse($signed['@context']),
        'proof' => [$signed['proof']],
    ] as $path => $replacement) {
        $changed = $signed;
        data_set($changed, $path, $replacement);
        expect(GatedProofService::verify($changed, $bob))->toBeFalse();
    }

    ActorKey::query()->where('profile_id', $bob->id)->update(['revoked_at' => now()]);
    expect(GatedProofService::verify($signed, $bob))->toBeFalse();
    Http::assertNothingSent();
});

it('discovers a missing assertion key only from the expected actor and reuses it', function (bool $correct) {
    $bob = gatedProofBob();
    $actor = gatedProofActor();

    if (! $correct) {
        $actor['assertionMethod'][0]['controller'] = 'https://other.example/users/eve';
    }

    Cache::put('helpers:url:public-ips:v2:'.hash('xxh128', 'other.example'), ['state' => Helpers::URL_OK, 'ips' => ['203.0.113.40']], 3600);
    Cache::put('instances:banned:domains', [], 3600);
    Http::fake([$bob->remote_url => Http::response(json_encode($actor), 200, ['Content-Type' => 'application/activity+json'])]);

    expect(GatedProofService::verify(gatedProofSample(), $bob))->toBe($correct)
        ->and(GatedProofService::verify(gatedProofSample(2), $bob))->toBe($correct);
    Http::assertSentCount(1);
})->with([true, false]);

it('preserves signed local comments and their attachments through JSON storage', function () {
    $profile = User::factory()->create()->refresh()->profile;
    $object = gatedProofSample();
    unset($object['proof'], $object['@context']);
    $object['attributedTo'] = $profile->permalink();
    $object['id'] = $profile->permalink('/comments/9');
    $object['content'] = "<p>🌨 Snow\u{2028}today!</p>";
    $object['attachment'] = collect([['type' => 'Image', 'focalPoint' => [-0.0, 0.125], 'url' => 'https://cdn.example/a.jpg']]);
    $signed = GatedProofService::sign($object, $profile);
    $saved = (new GatedComment(['payload' => $signed]))->payload;

    expect($saved['proof']['@context'])->toBe($saved['@context'])
        ->and($saved['proof']['verificationMethod'])->toBe($profile->permalink().'#ed25519-key')
        ->and(GatedProofService::verify($saved, $profile))->toBeTrue();

    $saved['attachment'][0]['url'] = 'https://cdn.example/b.jpg';
    expect(GatedProofService::verify($saved, $profile))->toBeFalse();

    foreach ([NAN, 9007199254740992, [2 => 'sparse'], new stdClass] as $bad) {
        expect(fn () => GatedProofService::sign($object + ['extra' => $bad], $profile))->toThrow(SignatureException::class);
    }
});

it('signs likes and undo activities for their own actor only', function (string $type) {
    $profile = User::factory()->create()->refresh()->profile;
    $other = User::factory()->create()->refresh()->profile;
    $object = [
        '@context' => 'https://www.w3.org/ns/activitystreams',
        'id' => $profile->permalink('#likes/9'),
        'type' => $type,
        'actor' => $profile->permalink(),
        'object' => 'https://other.example/users/bob/comments/9',
    ];
    $signed = GatedProofService::sign($object, $profile);

    expect(GatedProofService::verify($signed, $profile))->toBeTrue()
        ->and(GatedProofService::verify($signed, $other))->toBeFalse()
        ->and(fn () => GatedProofService::sign($object, $other))->toThrow(SignatureException::class);

    $object['id'] = 'https://other.example/likes/9';
    expect(fn () => GatedProofService::sign($object, $profile))->toThrow(SignatureException::class);
})->with(['Like', 'Undo']);

it('refuses an RSA fallback when no Ed25519 assertion key is available', function () {
    $profile = User::factory()->create()->refresh()->profile;
    ActorKeyService::revoke($profile, SignatureAlgorithm::Ed25519);
    config(['federation.activitypub.http_signatures.generate_keys' => false]);

    expect(fn () => GatedProofService::sign([
        'type' => 'Like',
        'id' => $profile->permalink('#likes/7'),
        'actor' => $profile->permalink(),
        'object' => 'https://other.example/users/bob/comments/9',
    ], $profile))->toThrow(SignatureException::class, 'An active Ed25519 assertion key is required');
});
