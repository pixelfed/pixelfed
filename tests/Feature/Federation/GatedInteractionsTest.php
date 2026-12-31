<?php

use App\Http\Controllers\FederationController;
use App\Jobs\Federation\DeliverGatedActivity;
use App\Jobs\LikePipeline\LikePipeline;
use App\Jobs\LikePipeline\UnlikePipeline;
use App\Models\GatedComment;
use App\Models\GatedConversation;
use App\Models\Like;
use App\Models\Profile;
use App\Models\QuoteAuthorization;
use App\Models\QuotePost;
use App\Models\Status;
use App\Models\User;
use App\Services\ActivityPubSignedFetchService;
use App\Services\Federation\GatedFederationService;
use App\Services\Federation\GatedInteractionService;
use App\Services\Federation\GatedLikeService;
use App\Services\Federation\GatedProofService;
use App\Services\GatedConversationService;
use App\Services\QuotePostService;
use App\Services\QuoteService;
use App\Services\StatusService;
use App\Transformer\ActivityPub\Verb\Announce;
use App\Util\ActivityPub\Helpers;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Queue::fake();
    Redis::spy();
    Http::preventStrayRequests();
    config([
        'instance.enable_cc' => false,
        'federation.activitypub.enabled' => true,
        'federation.protected_comments.enabled' => true,
        'federation.activitypub.http_signatures.generate_keys' => true,
    ]);
});

function gatedInteractionRemote(string $name): Profile
{
    $url = 'https://remote.example/users/'.$name;

    return Profile::factory()->remote()->create([
        'domain' => 'remote.example',
        'username' => '@'.$name.'@remote.example',
        'remote_url' => $url,
        'inbox_url' => $url.'/inbox',
        'last_fetched_at' => now(),
    ]);
}

function gatedInteractionRoot(Profile $owner): Status
{
    $url = $owner->domain ? $owner->permalink().'/posts/1' : null;
    $root = Status::factory()->photo()->create([
        'profile_id' => $owner->id,
        'object_url' => $url,
        'uri' => $url,
        'url' => $url,
        'local' => ! $url,
    ]);
    GatedConversation::create([
        'status_id' => $root->id,
        'profile_id' => $owner->id,
        'container_url' => $url ? $url.'/context' : null,
        'reply_policy' => GatedConversation::POLICY_OPEN,
    ]);

    return $root;
}

function gatedInteractionComment(Status $root, Profile $actor): Status
{
    $url = $actor->domain ? $actor->permalink().'/comments/1' : null;
    $status = Status::factory()->create([
        'profile_id' => $actor->id,
        'in_reply_to_id' => $root->id,
        'scope' => 'gated',
        'visibility' => 'direct',
        'object_url' => $url,
        'uri' => $url,
        'url' => $url,
        'local' => ! $url,
    ]);
    GatedComment::create([
        'conversation_id' => GatedConversationService::get($root->id)['id'],
        'status_id' => $status->id,
        'profile_id' => $actor->id,
        'object_url' => $status->url(),
        'state' => GatedComment::STATE_ADMITTED,
        'decided_at' => now(),
        'verified_at' => now(),
        'comment_revision' => 1,
        'payload' => ['id' => $status->url(), 'commentRevision' => 1, 'proof' => ['proofValue' => 'stored-proof']],
    ]);

    return $status;
}

it('delivers a signed like and undo on a local comment only to the remote root author', function () {
    $alice = gatedInteractionRemote('alice');
    $root = gatedInteractionRoot($alice);
    $bob = User::factory()->create()->refresh()->profile;
    $carol = User::factory()->create()->refresh()->profile;
    $comment = gatedInteractionComment($root, $bob);
    $like = Like::create(['profile_id' => $carol->id, 'status_id' => $comment->id]);

    (new LikePipeline($like))->handle();
    $queued = Queue::pushed(DeliverGatedActivity::class)->first()->activity();
    expect(GatedFederationService::currentDelivery($queued, $carol, $alice))->toBeTrue();
    (new UnlikePipeline($like))->handle();
    expect(GatedFederationService::currentDelivery($queued, $carol, $alice))->toBeFalse();

    Queue::assertPushed(DeliverGatedActivity::class, 2);
    foreach (['Like', 'Undo'] as $type) {
        Queue::assertPushed(DeliverGatedActivity::class, function ($job) use ($type, $alice, $carol, $comment, $like) {
            $activity = $job->activity();

            return $job->toProfileId() === (int) $alice->id && $activity['type'] === $type
                && $activity['to'] === $alice->permalink()
                && GatedProofService::verify($activity, $carol)
                && ($type === 'Like' ? $activity['object'] === $comment->url() : $activity['object']['id'] === $carol->permalink('#likes/'.$like->id));
        });
    }
});

it('forwards a local like on a remote comment in an author Announce with the original signed Like', function () {
    $alice = User::factory()->create()->refresh()->profile;
    $root = gatedInteractionRoot($alice);
    $bob = gatedInteractionRemote('bob');
    $carol = User::factory()->create()->refresh()->profile;
    $comment = gatedInteractionComment($root, $bob);
    $like = Like::create(['profile_id' => $carol->id, 'status_id' => $comment->id]);

    (new LikePipeline($like))->handle();

    $queued = Queue::pushed(DeliverGatedActivity::class)->first()->activity();
    expect(GatedFederationService::currentDelivery($queued, $alice, $bob))->toBeTrue();
    GatedConversationService::block($alice, GatedConversation::where('status_id', $root->id)->sole(), $bob, null);
    expect(GatedFederationService::currentDelivery($queued, $alice, $bob))->toBeFalse();
    Queue::assertPushed(DeliverGatedActivity::class, 1);
    Queue::assertPushed(DeliverGatedActivity::class, function ($job) use ($alice, $bob, $carol, $comment) {
        $activity = $job->activity();

        return $job->toProfileId() === (int) $bob->id && $activity['type'] === 'Announce'
            && $activity['actor'] === $alice->permalink() && $activity['to'] === $bob->permalink()
            && $activity['object']['object'] === $comment->object_url
            && GatedProofService::verify($activity['object'], $carol);
    });
});

it('binds remote likes to the signer and original Like ID and never forwards an unsigned object', function () {
    $alice = User::factory()->create()->refresh()->profile;
    $root = gatedInteractionRoot($alice);
    $bob = gatedInteractionRemote('bob');
    $carol = gatedInteractionRemote('carol');
    $comment = gatedInteractionComment($root, $bob);
    $like = [
        'id' => 'https://remote.example/likes/1', 'actor' => $carol->permalink(),
        'type' => 'Like', 'to' => $alice->permalink(), 'object' => $comment->object_url,
    ];
    $undo = [
        'id' => 'https://remote.example/undos/1', 'actor' => $carol->permalink(),
        'type' => 'Undo', 'to' => $alice->permalink(), 'object' => $like,
    ];
    GatedLikeService::process($like, fn () => $bob);
    expect($comment->refresh()->likes_count)->toBe(0);
    GatedLikeService::process($like, fn () => $carol);
    GatedLikeService::process($like, fn () => $carol);
    expect($comment->refresh()->likes_count)->toBe(1);
    GatedLikeService::process([...$undo, 'object' => [...$like, 'id' => $like['id'].'2']], fn () => $carol);
    expect($comment->refresh()->likes_count)->toBe(1);
    GatedLikeService::process($undo, fn () => $carol);
    GatedLikeService::process($like, fn () => $carol);
    expect($comment->refresh()->likes_count)->toBe(0);
    Queue::assertNotPushed(DeliverGatedActivity::class);
});

function gatedInteractionHosts(): void
{
    foreach (['remote.example', config('pixelfed.domain.app')] as $host) {
        Cache::put('helpers:url:public-ips:v2:'.hash('xxh128', $host), ['state' => Helpers::URL_OK, 'ips' => ['203.0.113.40']], 3600);
    }
    Cache::put('instances:banned:domains', [], 3600);
}

it('requires the root signer and the liker proof before accepting a relay for a local comment', function () {
    $alice = gatedInteractionRemote('alice');
    $root = gatedInteractionRoot($alice);
    $bob = User::factory()->create()->refresh()->profile;
    $carol = User::factory()->create()->refresh()->profile;
    $comment = gatedInteractionComment($root, $bob);
    $like = Like::create(['profile_id' => $carol->id, 'status_id' => $comment->id]);
    gatedInteractionHosts();

    GatedLikeService::deliver($like);
    $activity = Queue::pushed(DeliverGatedActivity::class)->first()->activity();
    $relay = [
        'id' => $alice->permalink().'/forward/1', 'type' => 'Announce', 'actor' => $alice->permalink(),
        'to' => $bob->permalink(), 'object' => $activity,
    ];

    GatedLikeService::process($relay, fn () => gatedInteractionRemote('wrong'));
    GatedLikeService::process([...$relay, 'object' => [...$activity, 'id' => $activity['id'].'0']], fn () => $alice);
    Queue::assertNotPushed(LikePipeline::class);
    GatedLikeService::process($relay, fn () => $alice);
    GatedLikeService::process($relay, fn () => $alice);
    Queue::assertPushed(LikePipeline::class, 1);
});

it('issues authorizations for self-shares and self-quotes and denies shares and quotes of comments', function () {
    $alice = User::factory()->create()->refresh()->profile;
    $bob = User::factory()->create()->refresh()->profile;
    $root = gatedInteractionRoot($alice);
    $comment = gatedInteractionComment($root, $alice);
    $share = Status::factory()->create(['profile_id' => $alice->id, 'type' => 'share', 'reblog_of_id' => $root->id]);
    $source = Status::factory()->photo()->create(['profile_id' => $alice->id]);
    $request = Request::create('/', 'GET');
    $request->attributes->set(ActivityPubSignedFetchService::SIGNER_ATTRIBUTE, gatedInteractionRemote('dave'));

    $announce = (new Announce)->transform($share);
    $stamp = app(FederationController::class)->userAnnounceAuthorization($request, $alice->username, (string) $share->id)->getData(true);
    expect($stamp['id'])->toBe($announce['announceAuthorization'])
        ->and($stamp['interactingObject'])->toBe($announce['id'])
        ->and($stamp['interactionTarget'])->toBe($announce['object'])
        ->and(GatedInteractionService::selfInteraction($root, (int) $bob->id))->toBeFalse()
        ->and(GatedInteractionService::selfInteraction($comment, (int) $alice->id))->toBeFalse()
        ->and(QuotePostService::decision($root, $bob))->toBe(QuotePostService::DENIED)
        ->and(QuotePostService::decision($comment, $alice))->toBe(QuotePostService::DENIED);

    $quote = QuotePostService::createLocal($source, $root);
    $auth = QuoteAuthorization::findOrFail($quote->quote_authorization_id);
    expect(QuotePostService::noteFields($source)['quoteAuthorization'])->toBe($auth->permalink());
    QuoteService::revoke($auth, false);
    expect(QuotePostService::noteFields($source))->toBe([]);
});

it('rejects unstamped remote self-quotes and checks the exact share ID and revocation', function () {
    $alice = gatedInteractionRemote('alice');
    $root = gatedInteractionRoot($alice);
    $source = Status::factory()->photo()->create(['profile_id' => $alice->id, 'object_url' => $alice->permalink().'/posts/2', 'local' => false]);
    gatedInteractionHosts();
    QuotePostService::fromRemote($source, ['quote' => $root->object_url]);
    expect(QuotePost::where('status_id', $source->id)->sole()->state)->toBe(QuotePost::STATE_REJECTED);

    $url = $alice->permalink().'/stamps/5';
    $activity = [
        'id' => $alice->permalink().'/shares/5', 'type' => 'Announce', 'actor' => $alice->permalink(),
        'object' => $root->object_url, 'to' => [GatedFederationService::PUBLIC],
    ];
    expect(GatedInteractionService::acceptsShare($root, $alice, $alice, $activity))->toBeFalse();
    $activity['announceAuthorization'] = $url;
    Http::fake([$url => Http::response(json_encode([
        'type' => 'AnnounceAuthorization', 'attributedTo' => $alice->permalink(), 'id' => $url,
        'interactingObject' => $activity['id'], 'interactionTarget' => $root->object_url,
    ]), 200, ['Content-Type' => 'application/activity+json'])]);
    expect(GatedInteractionService::acceptsShare($root, $alice, $alice, [...$activity, 'id' => $activity['id'].'1']))->toBeFalse()
        ->and(GatedInteractionService::acceptsShare($root, $alice, $alice, $activity))->toBeTrue();
    $share = Status::factory()->create([
        'profile_id' => $alice->id, 'type' => 'share', 'reblog_of_id' => $root->id,
        'local' => false, 'entities' => json_encode(['id' => $activity['id'], 'announceAuthorization' => $url]),
    ]);
    expect(StatusService::get($share->id)['reblog']['id'])->toBe((string) $root->id)
        ->and(GatedInteractionService::knownStamp(['actor' => $alice->permalink(), 'object' => $url]))->toBe($url);
    GatedInteractionService::revoked($alice, $url);
    expect(GatedInteractionService::acceptsShare($root, $alice, $alice, $activity))->toBeFalse()
        ->and(StatusService::get($share->id))->toBeNull();
});
