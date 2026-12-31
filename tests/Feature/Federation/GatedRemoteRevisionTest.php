<?php

use App\Jobs\Federation\DeliverGatedActivity;
use App\Models\Circle;
use App\Models\CircleProfile;
use App\Models\GatedConversation;
use App\Models\Profile;
use App\Models\Status;
use App\Models\User;
use App\Services\ActorKeyService;
use App\Services\Federation\GatedProofService;
use App\Services\Federation\GatedRemoteService;
use App\Services\Federation\GatedSnapshot;
use App\Services\GatedConversationService;
use App\Services\Status\ReplyCleanupService;
use App\Util\ActivityPub\Helpers;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;

require_once dirname(__DIR__, 2).'/Support/GatedSample.php';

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

    Cache::put('helpers:url:public-ips:v2:'.hash('xxh128', 'pixelfed.example'), ['state' => Helpers::URL_OK, 'ips' => ['203.0.113.40']], 3600);
    Cache::put('instances:banned:domains', [], 3600);
    $this->alice = Profile::factory()->remote()->create([
        'domain' => 'pixelfed.example',
        'username' => '@alice@pixelfed.example',
        'remote_url' => 'https://pixelfed.example/users/alice',
        'inbox_url' => 'https://pixelfed.example/users/alice/inbox',
    ]);
    $this->bob = gatedProofBob();
    ActorKeyService::syncRemote($this->bob, gatedProofActor());
    $sample = gatedProofSample();
    $this->root = Status::factory()->create([
        'profile_id' => $this->alice->id,
        'uri' => $sample['inReplyTo'],
        'object_url' => $sample['inReplyTo'],
        'local' => false,
    ]);
    $this->thread = GatedConversation::create([
        'status_id' => $this->root->id,
        'profile_id' => $this->alice->id,
        'container_url' => $sample['context'],
        'audience' => ['to' => $sample['to'], 'cc' => $sample['cc'], 'published' => $this->root->created_at->toIso8601ZuluString()],
        'synced_at' => now(),
    ])->refresh();
    $this->post = [
        'type' => 'GatedNote',
        'id' => $sample['inReplyTo'],
        'attributedTo' => $this->alice->remote_url,
        'context' => $sample['context'],
        'published' => $this->root->created_at->toIso8601ZuluString(),
        'interactionPolicy' => [
            'canReply' => ['automaticApproval' => $sample['to']],
            'canLike' => ['automaticApproval' => $sample['to']],
            'canAnnounce' => ['automaticApproval' => [$this->alice->remote_url]],
            'canQuote' => ['automaticApproval' => [$this->alice->remote_url]],
        ],
        ...$this->thread->audience,
    ];
    $this->collection = [
        'type' => 'OrderedCollection',
        'id' => $sample['context'],
        'attributedTo' => $this->alice->remote_url,
        'gatedPost' => $this->root->object_url,
    ];
});

function gatedRemoteChange(string $type, int $sequence, array $comment): array
{
    $actor = 'https://pixelfed.example/users/alice';

    return [
        'type' => $type,
        'id' => $actor.'/changes/'.$sequence,
        'actor' => $actor,
        'published' => now()->subSecond()->toIso8601ZuluString(),
        'conversationSequence' => $sequence,
        'object' => $type === 'Add' ? $comment : $comment['id'],
        'target' => $comment['context'],
        ...($type === 'Add' ? ['replyAuthorization' => $actor.'/authorizations/'.$sequence] : []),
    ];
}

it('keeps an early removal, verifies the signed edit and rejects stale and duplicate deliveries', function () {
    $signer = fn () => $this->alice;
    GatedRemoteService::remove(gatedRemoteChange('Remove', 2, gatedProofSample()), $signer);
    GatedRemoteService::add(gatedRemoteChange('Add', 1, gatedProofSample()), $signer);
    expect($this->thread->comments()->count())->toBe(0);

    $edit = gatedRemoteChange('Add', 3, gatedProofSample(2));
    GatedRemoteService::add($edit, $signer);
    GatedRemoteService::add($edit, $signer);
    GatedRemoteService::remove(gatedRemoteChange('Remove', 2, gatedProofSample()), $signer);

    $approved = $this->thread->comments()->sole();
    expect($approved->isAdmitted())->toBeTrue()
        ->and($approved->comment_revision)->toBe(2)
        ->and($approved->conversation_sequence)->toBe(3)
        ->and($approved->payload)->toBe($edit['object'])
        ->and($this->thread->fresh()->comments_count)->toBe(1)
        ->and($this->thread->fresh()->conversation_sequence)->toBe(0);

    GatedRemoteService::remove(gatedRemoteChange('Remove', 3, gatedProofSample()), $signer);
    GatedRemoteService::add($edit, $signer);
    expect($approved->fresh()->isAdmitted())->toBeFalse()
        ->and($this->thread->fresh()->comments_count)->toBe(0);
});

it('can replace a withdrawn remote copy after an edit is approved', function () {
    $signer = fn () => $this->alice;
    GatedRemoteService::add(gatedRemoteChange('Add', 1, gatedProofSample()), $signer);
    GatedRemoteService::remove(gatedRemoteChange('Remove', 2, gatedProofSample()), $signer);
    GatedRemoteService::add(gatedRemoteChange('Add', 3, gatedProofSample(2)), $signer);

    expect($this->thread->comments()->sole()->payload)->toBe(gatedProofSample(2))
        ->and($this->thread->fresh()->comments_count)->toBe(1);
});

it('rejects invalid approvals, wrong signer, foreign origin, tampered payload and stale timestamps', function () {
    $change = gatedRemoteChange('Add', 1, gatedProofSample());
    GatedRemoteService::add($change, fn () => $this->bob);

    foreach ([
        'object.content' => '<p>Changed</p>',
        'object.cc' => [],
        'object.proof' => [],
        'replyAuthorization' => 'https://pixelfed.example:8443/authorizations/7',
        'id' => 'https://other.example/adds/1',
        'published' => now()->subHours(2)->toIso8601ZuluString(),
        'conversationSequence' => '1',
    ] as $path => $value) {
        $copy = $change;
        data_set($copy, $path, $value);
        GatedRemoteService::add($copy, fn () => $this->alice);
    }

    expect($this->thread->comments()->count())->toBe(0);
    Http::assertNothingSent();
});

it('requires a complete consistent page chain with unique embedded comments', function () {
    $url = $this->thread->container_url;
    $page = [
        'id' => $url.'?page=1',
        'partOf' => $url,
        'type' => 'OrderedCollectionPage',
        'conversationSequence' => 3,
        'orderedItems' => [gatedProofSample()],
    ];
    $header = [...$this->collection, 'totalItems' => 1, 'conversationSequence' => 3, 'first' => $page['id']];
    expect(GatedSnapshot::read($header, fn () => $page))->toBe([gatedProofSample()['id'] => gatedProofSample()]);

    foreach ([
        ['conversationSequence' => 4],
        ['partOf' => $url.'/elsewhere'],
        ['orderedItems' => []],
        ['orderedItems' => [gatedProofSample()['id']]],
        ['next' => $page['id']],
        ['next' => 'https://other.example/page'],
    ] as $change) {
        expect(GatedSnapshot::read($header, fn () => [...$page, ...$change]))->toBeNull();
    }

    $header['totalItems'] = 2;
    expect(GatedSnapshot::read($header, fn () => [...$page, 'orderedItems' => [gatedProofSample(), gatedProofSample()]]))->toBeNull();
});

it('advances the sync floor only after validating all entries, preserving later pushes and removals', function () {
    $headers = ['Content-Type' => 'application/activity+json'];
    $source = [...$this->collection, 'totalItems' => 1, 'orderedItems' => [gatedProofSample()], 'conversationSequence' => 1];
    $invalid = $source;
    $invalid['orderedItems'][0]['content'] = 'changed';
    $empty = [...$this->collection, 'totalItems' => 0];
    Http::fake([
        $this->root->object_url => Http::response(json_encode($this->post), 200, $headers),
        $this->thread->container_url => Http::sequence()
            ->push(json_encode($invalid), 200, $headers)
            ->push(json_encode($source), 200, $headers)
            ->push(json_encode($empty + ['conversationSequence' => 2]), 200, $headers)
            ->push(json_encode($empty + ['conversationSequence' => 4]), 200, $headers),
    ]);

    GatedRemoteService::sync($this->thread->fresh());
    expect($this->thread->fresh()->conversation_sequence)->toBe(0);

    GatedRemoteService::sync($this->thread->fresh());
    expect($this->thread->fresh()->conversation_sequence)->toBe(1)
        ->and($this->thread->comments()->sole()->isAdmitted())->toBeTrue();

    GatedRemoteService::add(gatedRemoteChange('Add', 3, gatedProofSample(2)), fn () => $this->alice);
    GatedRemoteService::sync($this->thread->fresh());
    expect($this->thread->fresh()->conversation_sequence)->toBe(2)
        ->and($this->thread->comments()->sole()->comment_revision)->toBe(2)
        ->and($this->thread->comments()->sole()->isAdmitted())->toBeTrue();

    GatedRemoteService::sync($this->thread->fresh());
    GatedRemoteService::add(gatedRemoteChange('Add', 3, gatedProofSample(2)), fn () => $this->alice);
    expect($this->thread->fresh()->conversation_sequence)->toBe(4)
        ->and($this->thread->comments()->sole()->isAdmitted())->toBeFalse();
});

it('matches a receipt to a pending revision without treating it as publication', function () {
    $local = User::factory()->create()->refresh()->profile;
    $comment = Status::factory()->create([
        'profile_id' => $local->id,
        'scope' => GatedConversationService::SCOPE,
        'visibility' => GatedConversationService::VISIBILITY,
        'in_reply_to_id' => $this->root->id,
        'in_reply_to_profile_id' => $this->alice->id,
    ]);
    $pending = GatedConversationService::record(GatedConversationService::present($this->thread), $this->root, $comment, GatedConversationService::ASK)->refresh();
    GatedRemoteService::sendRequest($pending, $comment);
    $pending->refresh();
    expect($pending->request_url)->not->toBeNull();
    Queue::assertPushed(DeliverGatedActivity::class, fn ($job) => $job->toProfileId() === $this->alice->id
        && $job->activity()['instrument'] === $pending->payload && $job->activity()['object'] === $this->root->object_url);
    $delete = GatedRemoteService::deletion($comment, $local);
    expect($delete['activity']['target'])->toBe($this->thread->container_url)
        ->and($delete['activity']['object'])->toBe($pending->object_url)
        ->and($delete['inboxes'])->toBe([$this->alice->inbox_url]);

    $url = $this->alice->remote_url.'/authorizations/1';
    $receipt = [
        'type' => 'ReplyAuthorization',
        'id' => $url,
        'attributedTo' => $this->alice->remote_url,
        'interactionTarget' => $this->root->object_url,
        'interactingObject' => $pending->object_url,
        'conversationSequence' => 1,
        'commentRevision' => 1,
        'approvedProofValue' => $pending->payload['proof']['proofValue'],
    ];
    $accept = [
        'type' => 'Accept',
        'id' => $this->alice->remote_url.'/accepts/1',
        'actor' => $this->alice->remote_url,
        'to' => $local->permalink(),
        'object' => $pending->request_url,
        'result' => $url,
    ];
    $headers = ['Content-Type' => 'application/activity+json'];
    Http::fake([$url => Http::sequence()
        ->push(json_encode([...$receipt, 'approvedProofValue' => 'incorrect']), 200, $headers)
        ->push(json_encode($receipt), 200, $headers),
    ]);
    GatedRemoteService::answer($accept, fn () => $this->alice, true);
    expect($pending->refresh()->authorization_url)->toBeNull();
    GatedRemoteService::answer($accept, fn () => $this->alice, true);
    expect($pending->refresh()->isPending())->toBeTrue()
        ->and($pending->authorization_url)->toBe($url);

    $add = gatedRemoteChange('Add', 1, $pending->payload);
    GatedRemoteService::add($add, fn () => $this->alice);
    expect($pending->refresh()->isAdmitted())->toBeTrue()
        ->and($pending->verified_at)->not->toBeNull();
});

it('sends the exact signed edit once and ignores a rejection addressed to the original request', function () {
    $local = User::factory()->create()->refresh()->profile;
    $comment = Status::factory()->create([
        'profile_id' => $local->id,
        'scope' => GatedConversationService::SCOPE,
        'visibility' => GatedConversationService::VISIBILITY,
        'in_reply_to_id' => $this->root->id,
        'in_reply_to_profile_id' => $this->alice->id,
    ]);
    $pending = GatedConversationService::record(GatedConversationService::present($this->thread), $this->root, $comment, GatedConversationService::ASK)->refresh();
    GatedRemoteService::sendRequest($pending, $comment);
    $first = $pending->request_url;
    $edited = $pending->payload;
    unset($edited['proof']);
    $edited['commentRevision'] = 2;
    $edited['content'] = 'My update';
    $edited['updated'] = now()->toIso8601ZuluString();
    $signed = GatedProofService::sign($edited, $local);
    $pending->update(['payload' => $signed, 'comment_revision' => 2]);
    GatedRemoteService::sendUpdate($pending, $comment);
    GatedRemoteService::sendUpdate($pending, $comment);

    $reject = [
        'type' => 'Reject',
        'id' => $this->alice->remote_url.'/rejects/1',
        'actor' => $this->alice->remote_url,
        'to' => $local->permalink(),
        'object' => $first,
    ];
    GatedRemoteService::answer($reject, fn () => $this->alice, false);
    GatedRemoteService::remove(gatedRemoteChange('Remove', 2, $signed), fn () => $this->alice);
    expect($pending->refresh()->isPending())->toBeTrue()
        ->and($pending->request_url)->not->toBe($first);

    Queue::assertPushed(DeliverGatedActivity::class, 2);
    Queue::assertPushed(DeliverGatedActivity::class, fn ($job) => $job->activity()['type'] === 'Update'
        && $job->activity()['object'] === $signed && $job->activity()['id'] === $pending->request_url);
    GatedRemoteService::add(gatedRemoteChange('Add', 3, $signed), fn () => $this->alice);
    expect($pending->refresh()->isAdmitted())->toBeTrue();
});

it('requires immutable root addressing and applies explicit account rules ahead of public rules', function () {
    $profile = User::factory()->create()->refresh()->profile;
    $policy = [
        'canReply' => [
            'automaticApproval' => $this->post['to'],
            'manualApproval' => [$profile->permalink()],
        ],
        'canLike' => [],
        'canAnnounce' => [],
        'canQuote' => [],
    ];
    $update = [
        'type' => 'Update',
        'id' => $this->alice->remote_url.'/edits/1',
        'actor' => $this->alice->remote_url,
        'object' => [...$this->post, 'interactionPolicy' => $policy, 'content' => 'Changed'],
    ];

    foreach ([
        'cc' => [],
        'published' => now()->subDay()->toIso8601ZuluString(),
        'context' => $this->post['context'].'/elsewhere',
        'attributedTo' => $this->bob->permalink(),
        'inReplyTo' => $this->post['id'],
    ] as $property => $value) {
        $invalid = $update;
        $invalid['object'][$property] = $value;
        GatedRemoteService::updateRoot($invalid, $this->alice);
        expect($this->thread->refresh()->audience)->not->toHaveKey('interactionPolicy');
    }

    GatedRemoteService::updateRoot($update, $this->alice);
    expect($this->thread->refresh()->audience['interactionPolicy'])->toBe($policy)
        ->and(GatedRemoteService::decision(GatedConversationService::present($this->thread), $profile))->toBe(GatedConversationService::ASK);
});

it('expires delivered approvals relative to publication even after duplicate deliveries', function () {
    $add = gatedRemoteChange('Add', 1, gatedProofSample());
    $add['published'] = now()->subMinutes(59)->toIso8601ZuluString();
    GatedRemoteService::add($add, fn () => $this->alice);
    $gated = $this->thread->comments()->sole();
    expect(GatedConversationService::comment($gated->status_id))->not->toBeNull();

    $this->travel(2)->minutes();
    GatedRemoteService::add($add, fn () => $this->alice);
    expect(GatedConversationService::comment($gated->status_id))->toBeNull()
        ->and(GatedConversationService::summary($this->root->id)['comments_count'])->toBe(0);
});

it('signs a private sync as a circle member and refuses to follow redirects', function () {
    $member = User::factory()->create()->refresh()->profile;
    $circle = Circle::create([
        'profile_id' => $this->alice->id,
        'remote_url' => 'https://pixelfed.example/circles/1',
        'name' => 'Friends',
        'scope' => 'private',
        'active' => true,
    ]);
    $this->root->update(['scope' => 'circle', 'visibility' => 'direct']);
    $this->thread->update(['circle_id' => $circle->id, 'audience' => ['to' => [$circle->remote_url]]]);
    $post = [...$this->post, 'to' => [$circle->remote_url], 'cc' => []];
    $headers = ['Content-Type' => 'application/activity+json'];
    Http::fake([
        $post['id'] => Http::response(json_encode($post), 200, $headers),
        $post['context'] => Http::response('', 302, ['Location' => 'https://pixelfed.example/copy']),
    ]);
    GatedRemoteService::sync($this->thread->fresh());
    Http::assertNothingSent();

    CircleProfile::create(['owner_id' => $this->alice->id, 'circle_id' => $circle->id, 'profile_id' => $member->id]);
    GatedRemoteService::sync($this->thread->fresh());
    Http::assertSentCount(2);

    foreach (Http::recorded() as [$request]) {
        expect(json_encode($request->headers(), JSON_UNESCAPED_SLASHES))->toContain($member->permalink());
    }
});

it('leaves a signed child in the conversation when its parent is removed', function () {
    $signer = fn () => $this->alice;
    GatedRemoteService::add(gatedRemoteChange('Add', 1, gatedProofSample()), $signer);
    $original = $this->thread->comments()->sole();
    $parent = $original->status;
    $local = User::factory()->create()->refresh()->profile;
    $comment = Status::factory()->create([
        'profile_id' => $local->id,
        'scope' => GatedConversationService::SCOPE,
        'visibility' => GatedConversationService::VISIBILITY,
        'in_reply_to_id' => $parent->id,
        'in_reply_to_profile_id' => $parent->profile_id,
    ]);
    $child = GatedConversationService::record(GatedConversationService::present($this->thread), $parent, $comment, GatedConversationService::ASK)->refresh();
    GatedRemoteService::sendRequest($child, $comment);
    GatedRemoteService::add(gatedRemoteChange('Add', 2, $child->payload), $signer);
    expect($child->fresh()->isAdmitted())->toBeTrue();

    GatedRemoteService::remove(gatedRemoteChange('Remove', 3, gatedProofSample()), $signer);
    ReplyCleanupService::releaseRepliesOf($parent);
    expect($child->refresh()->isAdmitted())->toBeTrue()
        ->and($child->parent_url)->toBe($original->object_url)
        ->and($child->payload['inReplyTo'])->toBe($original->object_url)
        ->and($comment->fresh()->in_reply_to_id)->toBe($this->root->id)
        ->and($this->root->fresh()->reply_count)->toBe(1)
        ->and($this->thread->fresh()->comments_count)->toBe(1);
});
