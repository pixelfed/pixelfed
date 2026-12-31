<?php

use App\Jobs\InboxPipeline\ActivityHandler;
use App\Jobs\InboxPipeline\DeleteWorker;
use App\Models\Status;
use App\Models\User;
use App\Services\Federation\GatedFederationService;
use App\Services\GatedConversationService;
use App\Util\ActivityPub\Helpers;
use App\Util\ActivityPub\HttpSignature;
use App\Util\ActivityPub\KeyPair;
use App\Util\ActivityPub\Signatures\SignatureFormat;
use App\Util\ActivityPub\Signatures\SigningKey;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

require_once dirname(__DIR__, 2).'/Support/GatedSample.php';

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Queue::fake();
    Http::preventStrayRequests();
    config([
        'instance.enable_cc' => false,
        'federation.activitypub.enabled' => true,
        'federation.protected_comments.enabled' => true,
    ]);
    Cache::put('helpers:url:public-ips:v2:'.hash('xxh128', 'other.example'), ['state' => Helpers::URL_OK, 'ips' => ['203.0.113.40']], 3600);
    Cache::put('instances:banned:domains', [], 3600);

    $owner = User::factory()->create()->refresh()->profile;
    $root = Status::factory()->photo()->create(['profile_id' => $owner->id]);
    $this->thread = GatedConversationService::protect($root, 'anyone', false, false);
    $this->userInbox = '/users/'.$owner->username.'/inbox';

    $key = KeyPair::generate();
    $this->bob = gatedProofBob();
    $this->bob->forceFill(['public_key' => $key['public'], 'key_id' => $this->bob->permalink().'#main-key'])->save();
    $this->signer = new SigningKey($this->bob->key_id, $key['private']);
    $this->withdrawal = [
        '@context' => GatedFederationService::AS_CONTEXT,
        'id' => $this->bob->permalink().'/deletes/9',
        'type' => 'Delete',
        'actor' => $this->bob->permalink(),
        'to' => [$owner->permalink()],
        'object' => gatedProofSample()['id'],
        'target' => GatedFederationService::containerUrl($root),
    ];
});

function sendGatedWithdrawal(string $path, array $activity, SignatureFormat $format, bool $changeBody = false): void
{
    $body = json_encode($activity, JSON_UNESCAPED_SLASHES);
    $headers = HttpSignature::signWith(test()->signer, $format, 'post', url($path), $body, ['Content-Type' => 'application/activity+json']);

    if ($changeBody) {
        $body = str_replace('/comments/9', '/comments/10', $body);
    }

    test()->call('POST', $path, [], [], [], test()->transformHeadersToServerVars($headers), $body)->assertOk();
}

it('remembers a signed withdrawal before the first reply request on either inbox', function (bool $shared, SignatureFormat $format) {
    sendGatedWithdrawal($shared ? '/f/inbox' : $this->userInbox, $this->withdrawal, $format);
    Queue::assertPushed(DeleteWorker::class, 1);
    Queue::pushed(DeleteWorker::class)->first()->handle();
    Queue::assertPushed(ActivityHandler::class, 1);
    Queue::pushed(ActivityHandler::class)->first()->handle();

    $this->assertDatabaseHas('gated_submissions', [
        'conversation_id' => $this->thread->id,
        'profile_id' => $this->bob->id,
        'object_url' => $this->withdrawal['object'],
    ]);
    Http::assertNothingSent();
})->with([[true, SignatureFormat::Cavage], [false, SignatureFormat::Rfc9421]]);

it('rejects an altered withdrawal before recording it', function () {
    sendGatedWithdrawal($this->userInbox, $this->withdrawal, SignatureFormat::Cavage, true);
    Queue::assertPushed(DeleteWorker::class, 1);
    Queue::pushed(DeleteWorker::class)->first()->handle();
    Queue::assertNotPushed(ActivityHandler::class);
    $this->assertDatabaseCount('gated_submissions', 0);
});

it('ignores unknown deletes outside their local gated collection or recipient', function () {
    $other = Status::factory()->photo()->create(['profile_id' => $this->thread->profile_id]);

    foreach ([
        ['target' => GatedFederationService::containerUrl($other)],
        ['target' => 'https://remote.example/p/alice/1/context'],
        ['target' => $this->withdrawal['target'].'?page=2'],
        ['to' => [GatedFederationService::PUBLIC]],
        ['object' => 'https://other.example:8443/comments/9'],
        ['object' => 'https://different.example/comments/9'],
    ] as $change) {
        sendGatedWithdrawal('/f/inbox', $change + $this->withdrawal, SignatureFormat::Cavage);
    }

    Queue::assertNotPushed(DeleteWorker::class);
    $this->assertDatabaseCount('gated_submissions', 0);
});
