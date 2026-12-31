<?php

use App\Federation\Handlers\GatedConversationHandler;
use App\Federation\Validators\ReplyRequestValidator;
use App\Http\Controllers\GatedObjectController;
use App\Models\GatedComment;
use App\Models\Status;
use App\Models\User;
use App\Services\ActivityPubSignedFetchService;
use App\Services\ActorKeyService;
use App\Services\Federation\GatedFederationService;
use App\Services\Federation\GatedProofService;
use App\Services\GatedConversationService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Laravel\Passport\Passport;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

require_once dirname(__DIR__, 2).'/Support/GatedSample.php';

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Queue::fake();
    Http::preventStrayRequests();
    config([
        'app.url' => 'https://pixelfed.example',
        'instance.enable_cc' => false,
        'federation.activitypub.enabled' => true,
        'federation.protected_comments.enabled' => true,
        'federation.activitypub.http_signatures.generate_keys' => true,
    ]);
    URL::forceRootUrl(config('app.url'));
    URL::forceScheme('https');
    $this->alice = User::factory()->create(['username' => 'alice'])->refresh()->profile;
    $this->root = Status::factory()->photo()->create(['profile_id' => $this->alice->id, 'id' => 1]);
    $this->thread = GatedConversationService::protect($this->root, 'anyone', false, false)->refresh();
    $this->bob = gatedProofBob();
    ActorKeyService::syncRemote($this->bob, gatedProofActor());
    $this->request = [
        'type' => 'ReplyRequest',
        'id' => $this->bob->permalink().'/requests/9',
        'actor' => $this->bob->permalink(),
        'to' => [$this->alice->permalink()],
        'object' => $this->root->url(),
        'instrument' => gatedProofSample(),
    ];
    $this->edit = [
        'type' => 'Update',
        'id' => $this->bob->permalink().'/updates/9',
        'actor' => $this->bob->permalink(),
        'to' => $this->alice->permalink(),
        'object' => gatedProofSample(2),
    ];
});

it('binds a manual decision to the signed version and revokes it before accepting an edit', function () {
    GatedConversationHandler::replyRequest($this->request, $this->bob);
    $gated = GatedComment::sole();
    expect($gated->isPending())->toBeTrue()
        ->and($gated->payload)->toBe(gatedProofSample())
        ->and(GatedConversationService::approve($gated, $this->alice))->toBeTrue();

    $first = GatedFederationService::stampObject($gated, $this->root, $this->alice);
    $add = GatedFederationService::addActivity($this->root, $gated, $gated->payload, $gated->event_at);
    expect($first['conversationSequence'])->toBe(1)
        ->and($first['approvedProofValue'])->toBe(gatedProofSample()['proof']['proofValue'])
        ->and($add['object'])->toBe(gatedProofSample())
        ->and($add['replyAuthorization'])->toBe($first['id'])
        ->and($add['conversationSequence'])->toBe(1);

    GatedConversationHandler::update($this->edit, $this->bob);
    $gated->refresh();
    expect($gated->isPending())->toBeTrue()
        ->and($gated->authorization_url)->toBeNull()
        ->and($gated->request_url)->toBe($this->edit['id'])
        ->and($gated->payload)->toBe(gatedProofSample(2))
        ->and($this->thread->refresh()->conversation_sequence)->toBe(2)
        ->and($this->thread->comments_count)->toBe(0)
        ->and($this->root->refresh()->reply_count)->toBe(0)
        ->and(GatedConversationService::approve($gated, $this->alice))->toBeTrue();

    $second = GatedFederationService::stampObject($gated, $this->root, $this->alice);
    expect($second['id'])->not->toBe($first['id'])
        ->and($second['commentRevision'])->toBe(2)
        ->and($second['conversationSequence'])->toBe(3)
        ->and($second['approvedProofValue'])->toBe(gatedProofSample(2)['proof']['proofValue']);

    GatedConversationHandler::update($this->edit, $this->bob);
    GatedConversationHandler::replyRequest($this->request, $this->bob);
    expect($gated->refresh()->request_url)->toBe($this->edit['id'])
        ->and(GatedConversationService::remove($gated, $this->alice))->toBeTrue()
        ->and(GatedConversationService::remove($gated, $this->alice))->toBeFalse()
        ->and($this->thread->refresh()->conversation_sequence)->toBe(4)
        ->and($this->thread->comments_count)->toBe(0)
        ->and($gated->payload)->toBeNull();

    GatedConversationHandler::replyRequest($this->request, $this->bob);
    expect(GatedComment::sole()->state)->toBe(GatedComment::STATE_REMOVED);
    Http::assertNothingSent();
});

it('rejects stale review decisions, changed recipients and approvals after locking', function () {
    GatedConversationHandler::replyRequest($this->request + ['cc' => [$this->bob->permalink()]], $this->bob);
    $forged = $this->request;
    $forged['instrument']['content'] = 'changed';
    GatedConversationHandler::replyRequest($forged, $this->bob);
    expect(GatedComment::count())->toBe(0);
    GatedConversationHandler::replyRequest($this->request, $this->bob);
    $old = GatedComment::sole();
    GatedConversationHandler::update($this->edit, $this->bob);
    expect(GatedConversationService::approve($old, $this->alice))->toBeFalse()
        ->and(GatedConversationService::decline($old, $this->alice))->toBeFalse()
        ->and($old->refresh()->comment_revision)->toBe(2);
    $this->thread->update(['locked_at' => now()]);
    expect(GatedConversationService::approve($old, $this->alice))->toBeFalse()
        ->and($this->thread->refresh()->conversation_sequence)->toBe(0);
});

it('does not approve revision one after a verified update arrived first', function () {
    GatedConversationHandler::update($this->edit, $this->bob);
    GatedConversationHandler::replyRequest($this->request, $this->bob);
    expect(GatedComment::count())->toBe(0);
});

it('signs local replies, preserves the approved bytes in pages and reopens edits for moderation', function () {
    $author = User::factory()->create()->refresh()->profile;
    $comment = Status::factory()->create([
        'profile_id' => $author->id,
        'in_reply_to_id' => $this->root->id,
        'in_reply_to_profile_id' => $this->alice->id,
        'scope' => 'gated',
        'visibility' => 'direct',
    ]);
    $gated = GatedConversationService::record(GatedConversationService::present($this->thread), $this->root, $comment, 'ask');
    expect(GatedProofService::verify($gated->payload, $author))->toBeTrue()
        ->and(GatedConversationService::approve($gated, $this->alice))->toBeTrue();

    $controller = new GatedObjectController;
    $fetch = Request::create('/p/alice/1/context');
    $fetch->attributes->set(ActivityPubSignedFetchService::SIGNER_ATTRIBUTE, $this->bob);
    $collection = $controller->container($fetch, 'alice', '1')->getData(true);
    expect($collection['gatedPost'])->toBe($this->root->url())
        ->and($collection['conversationSequence'])->toBe(1)
        ->and($collection['first']['conversationSequence'])->toBe(1)
        ->and($collection['first']['orderedItems'])->toBe([$gated->payload]);

    GatedConversationService::edit($comment, ['status' => 'Edited caption']);
    expect($gated->refresh()->isPending())->toBeTrue()
        ->and($gated->comment_revision)->toBe(2)
        ->and($gated->payload['content'])->toContain('Edited caption')
        ->and(GatedProofService::verify($gated->payload, $author))->toBeTrue()
        ->and(GatedConversationService::isAdmittedComment($comment->id))->toBeFalse()
        ->and($this->thread->refresh()->conversation_sequence)->toBe(2);
});

it('rejects invalid origins, non-integer revisions and extra comment policy or addressing', function () {
    $sample = gatedProofSample();
    expect(ReplyRequestValidator::sameOrigin('https://other.example:443/post', $this->bob->permalink()))->toBeTrue();
    foreach ([
        ['commentRevision' => '1'], ['commentRevision' => 0], ['commentRevision' => 2],
        ['bcc' => []], ['bto' => []], ['audience' => null], ['interactionPolicy' => []],
        ['id' => 'https://other.example:81/post'], ['id' => 'http://other.example/post'],
        ['inReplyTo' => $sample['id']], ['published' => 'yesterday'],
    ] as $changes) {
        expect(ReplyRequestValidator::comment(array_replace($sample, $changes), $this->bob->permalink()))->toBeFalse();
    }
});

it('requires the revision shown in the inbox when moderating through the API', function () {
    GatedConversationHandler::replyRequest($this->request, $this->bob);
    $comment = GatedComment::sole();
    Passport::actingAs($this->alice->user, ['read', 'write']);
    $url = '/api/v1.2/comment-requests/'.$comment->id.'/approve';
    $this->getJson('/api/v1.2/statuses/1/comment-requests')->assertOk()->assertJsonPath('0.comment_revision', 1);
    GatedConversationHandler::update($this->edit, $this->bob);
    $this->postJson($url)->assertUnprocessable();
    $this->postJson($url, ['comment_revision' => 1])->assertConflict();
    $this->postJson($url, ['comment_revision' => 2])->assertOk()->assertJsonPath('state', 'admitted');
    expect($comment->refresh()->comment_revision)->toBe(2);
});

it('creates an actual local comment with a signed first revision through the composer', function () {
    $writer = User::factory()->create(['last_active_at' => now()])->refresh();
    Passport::actingAs($writer, ['read', 'write']);
    $this->postJson('/api/v1/statuses', [
        'status' => 'Nice photo!',
        'in_reply_to_id' => '1',
    ])->assertSuccessful();

    $comment = GatedComment::sole();
    expect($comment->isPending())->toBeTrue()
        ->and($comment->payload['commentRevision'])->toBe(1)
        ->and(GatedProofService::verify($comment->payload, $writer->profile))->toBeTrue()
        ->and($this->root->refresh()->reply_count)->toBe(0);
});

it('stops serving a withdrawn receipt and suppresses queued Adds and decisions', function () {
    GatedConversationHandler::replyRequest($this->request, $this->bob);
    $comment = GatedComment::sole();
    expect(GatedConversationService::approve($comment, $this->alice))->toBeTrue();

    $controller = new GatedObjectController;
    $fetch = Request::create($comment->authorization_url);
    $fetch->attributes->set(ActivityPubSignedFetchService::SIGNER_ATTRIBUTE, $this->bob);
    $id = (string) $comment->id;
    $stamp = $controller->stamp($fetch, 'alice', $id, '1')->getData(true);
    $activity = GatedFederationService::addActivity($this->root, $comment, $comment->payload, $comment->event_at);
    $accept = GatedFederationService::acceptActivity($comment, $this->alice, $this->bob);
    $inboxes = ['https://other.example/inbox'];

    expect($stamp['id'])->toBe($comment->authorization_url)
        ->and(GatedFederationService::deliveryInboxes($activity, $inboxes))->toBe($inboxes)
        ->and(GatedFederationService::currentDelivery($accept, $this->alice, $this->bob))->toBeTrue();

    GatedConversationHandler::update($this->edit, $this->bob);
    expect(GatedFederationService::deliveryInboxes($activity, $inboxes))->toBe([])
        ->and(GatedFederationService::currentDelivery($accept, $this->alice, $this->bob))->toBeFalse()
        ->and(fn () => $controller->stamp($fetch, 'alice', $id, '1'))->toThrow(NotFoundHttpException::class)
        ->and(GatedConversationService::approve($comment->refresh(), $this->alice))->toBeTrue()
        ->and(fn () => $controller->stamp($fetch, 'alice', $id, '1'))->toThrow(NotFoundHttpException::class);
});

it('keeps the post owner able to reply while comments are locked and omits empty policy lists', function () {
    $this->thread->update(['locked_at' => now()]);
    $object = GatedFederationService::rootObject($this->root, $this->thread);
    $policy = $object['interactionPolicy'];
    expect($object)->not->toHaveKey('inReplyTo')
        ->and(array_keys($policy))->toBe(['canReply', 'canLike', 'canAnnounce', 'canQuote'])
        ->and($policy['canReply'])->toBe(['automaticApproval' => [$this->alice->permalink()]])
        ->and(GatedConversationService::canComment(GatedConversationService::present($this->thread), $this->bob))->toBe('no');
    $comment = Status::factory()->create([
        'profile_id' => $this->alice->id,
        'in_reply_to_id' => $this->root->id,
        'in_reply_to_profile_id' => $this->alice->id,
        'scope' => 'gated',
        'visibility' => 'direct',
    ]);
    $gated = GatedConversationService::record(GatedConversationService::present($this->thread), $this->root, $comment, 'yes');
    expect($gated->isAdmitted())->toBeTrue()
        ->and($gated->conversation_sequence)->toBe(1)
        ->and(GatedProofService::verify($gated->payload, $this->alice))->toBeTrue();
});
