<?php

use App\Federation\Handlers\GatedInboxHandler;
use App\Jobs\Federation\DeliverGatedActivity;
use App\Jobs\Federation\SyncGatedContainer;
use App\Jobs\InboxPipeline\InboxValidator;
use App\Jobs\StatusPipeline\RemoteStatusDelete;
use App\Jobs\StatusPipeline\StatusActivityPubDeliver;
use App\Models\Follower;
use App\Models\GatedComment;
use App\Models\GatedConversation;
use App\Models\Like;
use App\Models\Notification;
use App\Models\Profile;
use App\Models\Status;
use App\Models\User;
use App\Services\ActivityPubFetchService;
use App\Services\Federation\GatedFederationService;
use App\Services\Federation\GatedLikeService;
use App\Services\Federation\GatedRemoteService;
use App\Services\GatedConversationService;
use App\Util\ActivityPub\Helpers;
use App\Util\ActivityPub\Signatures\Rfc9421;
use App\Util\ActivityPub\Signatures\SigningKey;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Laravel\Passport\Passport;

require_once dirname(__DIR__, 2).'/Support/GatedSample.php';

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Redis::spy();
    Queue::fake();
    Http::fake();

    config([
        'instance.enable_cc' => false,
        'federation.activitypub.enabled' => true,
        'federation.protected_comments.enabled' => true,
        'federation.activitypub.http_signatures.generate_keys' => true,
    ]);

    premSeedHosts();
});

function premSeedHosts(array $hosts = ['peer.example', 'other.example', 'third.example']): void
{
    $hosts[] = config('pixelfed.domain.app');

    foreach ($hosts as $host) {
        Cache::put(
            'helpers:url:public-ips:v2:'.hash('xxh128', $host),
            ['state' => Helpers::URL_OK, 'ips' => ['203.0.113.40']],
            3600
        );
    }

    Cache::put('instances:banned:domains', [], 1209600);
}

function premUser(): User
{
    $user = User::factory()->create();
    $user->last_active_at = now();
    $user->save();
    $user->refresh();
    $user->profile->forceFill(['created_at' => now()->subYear()])->saveQuietly();

    return $user->fresh();
}

function premRemote(string $domain = 'peer.example', string $username = 'bob', bool $keys = false): Profile
{
    $actor = "https://{$domain}/users/{$username}";
    $attributes = [
        'domain' => $domain,
        'username' => "@{$username}@{$domain}",
        'remote_url' => $actor,
        'key_id' => "{$actor}#main-key",
        'inbox_url' => "{$actor}/inbox",
        'sharedInbox' => "https://{$domain}/inbox",
        'last_fetched_at' => now(),
    ];

    if ($keys) {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $private);
        $attributes['public_key'] = openssl_pkey_get_details($key)['key'];
        Cache::put('prem:private:'.$actor, $private, 3600);
    }

    $profile = Profile::factory()->remote()->create($attributes);
    $profile->forceFill(['created_at' => now()->subYear()])->saveQuietly();

    return $profile->fresh();
}

function premPolicy(Profile $owner, array $automatic, array $manual = []): array
{
    return [
        'canReply' => ['automaticApproval' => $automatic, 'manualApproval' => $manual],
        'canLike' => ['automaticApproval' => [GatedFederationService::PUBLIC], 'manualApproval' => []],
        'canAnnounce' => ['automaticApproval' => [$owner->remote_url], 'manualApproval' => []],
        'canQuote' => ['automaticApproval' => [$owner->remote_url], 'manualApproval' => []],
    ];
}

function premRootNote(Profile $owner, string $path = '1', array $overrides = []): array
{
    $id = "https://{$owner->domain}/p/bob/{$path}";

    return array_merge([
        'id' => $id,
        'type' => 'GatedNote',
        'attributedTo' => $owner->remote_url,
        'url' => $id,
        'content' => '<p>First snow of the year.</p>',
        'published' => now()->subMinutes(5)->toAtomString(),
        'to' => [GatedFederationService::PUBLIC],
        'cc' => [$owner->remote_url.'/followers'],
        'context' => $id.'/context',
        'interactionPolicy' => premPolicy($owner, [$owner->remote_url.'/followers'], [GatedFederationService::PUBLIC]),
    ], $overrides);
}

function premCreate(Profile $owner, array $object): array
{
    return [
        '@context' => GatedFederationService::CONTEXT,
        'id' => $object['id'].'/activity',
        'type' => 'Create',
        'actor' => $owner->remote_url,
        'to' => $object['to'],
        'cc' => $object['cc'],
        'object' => $object,
    ];
}

function premProcess(array $payload, ?Profile $signer): bool
{
    return GatedInboxHandler::process($payload, fn () => $signer);
}

function premRoot(Profile $owner, string $path = '1', array $overrides = []): Status
{
    $note = premRootNote($owner, $path, $overrides);

    premProcess(premCreate($owner, $note), $owner);

    $root = Status::where('object_url', $note['id'])->firstOrFail();
    premConversation($root)->update(['synced_at' => now()]);

    return $root;
}

function premConversation(Status $root): GatedConversation
{
    return GatedConversation::where('status_id', $root->id)->firstOrFail();
}

function premLocalComment(User $author, Status $root, string $text = 'Lovely light.'): Status
{
    Passport::actingAs($author, ['read', 'write']);

    $id = test()->postJson('/api/v1/statuses', ['status' => $text, 'in_reply_to_id' => $root->id])->assertOk()->json('id');

    return Status::findOrFail($id);
}

function premRemoteNote(Profile $author, Status $root, string $path, array $overrides = []): array
{
    $conversation = premConversation($root);

    return gatedSign(array_merge([
        'id' => $author->remote_url.'/comments/'.$path,
        'type' => 'GatedNote',
        'attributedTo' => $author->remote_url,
        'inReplyTo' => $root->object_url,
        'context' => $conversation->container_url,
        'to' => $conversation->audience['to'],
        'cc' => $conversation->audience['cc'],
        'published' => now()->subMinutes(2)->toAtomString(),
        'content' => '<p>Beautiful light.</p>',
        'commentRevision' => 1,
    ], $overrides), $author);
}

function premRelay(string $type, Profile $owner, Status $root, array|string $object, int $sequence = 1): array
{
    $conversation = premConversation($root);

    return [
        '@context' => GatedFederationService::RELAY_CONTEXT,
        'id' => $owner->remote_url.'#gated/'.strtolower($type).'s/'.$sequence,
        'type' => $type,
        'actor' => $owner->remote_url,
        'published' => now()->subSecond()->toAtomString(),
        'conversationSequence' => $sequence,
        'to' => $conversation->audience['to'],
        'cc' => $conversation->audience['cc'],
        'target' => $conversation->container_url,
        'object' => $object,
        ...($type === 'Add' ? ['replyAuthorization' => $owner->remote_url.'/reply_authorizations/'.$sequence] : []),
    ];
}

function premContainer(Status $root, Profile $owner, int $sequence, array $comments): array
{
    return [
        '@context' => GatedFederationService::RELAY_CONTEXT,
        'id' => premConversation($root)->container_url,
        'type' => 'OrderedCollection',
        'attributedTo' => $owner->remote_url,
        'gatedPost' => $root->object_url,
        'conversationSequence' => $sequence,
        'totalItems' => count($comments),
        'orderedItems' => $comments,
    ];
}

function premServe(array $bodies): void
{
    Http::swap(new HttpFactory);
    Http::preventStrayRequests();
    Http::fake(collect($bodies)->map(fn (array $body) => Http::response(json_encode($body), 200, ['Content-Type' => 'application/activity+json']))->all());
}

function premSeedFetch(string $url, array $body): void
{
    $host = strtolower((string) parse_url($url, PHP_URL_HOST));

    Cache::put(ActivityPubFetchService::CACHE_KEY.base64_encode($host).':'.hash('sha256', $url), json_encode($body), 450);
}

function premFetch($test, Profile $signer, string $path)
{
    $url = rtrim(config('app.url'), '/').$path;
    $key = new SigningKey($signer->key_id, Cache::get('prem:private:'.$signer->remote_url));
    $headers = Rfc9421::sign($key, 'GET', $url, [], ['@method', '@target-uri']);

    return $test->call('GET', $url, [], [], [], [
        'HTTP_ACCEPT' => 'application/activity+json',
        'HTTP_SIGNATURE_INPUT' => $headers['Signature-Input'],
        'HTTP_SIGNATURE' => $headers['Signature'],
    ]);
}

function premSent(string $type, ?callable $check = null): void
{
    Queue::assertPushed(DeliverGatedActivity::class, fn ($job) => ($job->activity()['type'] ?? null) === $type
        && ($check === null || $check($job->activity(), $job)));
}

describe('protected posts from other servers', function () {
    it('stores a GatedNote root with its container, audience and policy', function () {
        $bob = premRemote();
        $root = premRoot($bob);
        $conversation = premConversation($root);

        expect((bool) $root->local)->toBeFalse()
            ->and($root->scope)->toBe('public')
            ->and($conversation->container_url)->toBe($root->object_url.'/context')
            ->and($conversation->audience['cc'])->toBe([$bob->remote_url.'/followers'])
            ->and($conversation->policyName())->toBe('followers')
            ->and($conversation->isLocked())->toBeFalse()
            ->and(GatedConversationService::isProtected($root->id))->toBeTrue();
    });

    it('refuses roots with extra types, from someone else, or not addressed to the public', function () {
        $bob = premRemote();
        $mallory = premRemote('peer.example', 'mallory');

        premProcess(premCreate($bob, premRootNote($bob, '2', ['type' => ['GatedNote', 'Note']])), $bob);
        premProcess(premCreate($bob, premRootNote($bob, '3')), $mallory);
        premProcess(premCreate($bob, premRootNote($bob, '4', ['to' => [$bob->remote_url.'/followers'], 'cc' => []])), $bob);
        premProcess(premCreate($bob, premRootNote($bob, '5', ['context' => 'https://other.example/c/5'])), $bob);

        expect(Status::count())->toBe(0)
            ->and(GatedConversation::count())->toBe(0);
    });

    it('reads the comment policy from interactionPolicy', function () {
        $bob = premRemote();
        $public = GatedFederationService::PUBLIC;

        expect(GatedRemoteService::policy(premPolicy($bob, [$public]), $bob))->toBe([GatedConversation::POLICY_OPEN, false])
            ->and(GatedRemoteService::policy(premPolicy($bob, [$bob->remote_url], [$public]), $bob))->toBe([GatedConversation::POLICY_ANYONE, false])
            ->and(GatedRemoteService::policy(premPolicy($bob, [$bob->remote_url.'/following'], [$public]), $bob))->toBe([GatedConversation::POLICY_FOLLOWING, false])
            ->and(GatedRemoteService::policy(premPolicy($bob, [$bob->remote_url, 'https://other.example/users/dana']), $bob))->toBe([GatedConversation::POLICY_MENTIONED, false])
            ->and(GatedRemoteService::policy(premPolicy($bob, [$bob->remote_url]), $bob))->toBe([GatedConversation::POLICY_ANYONE, true]);
    });

    it('applies an Update of the root from its owner and ignores one from anyone else', function () {
        $bob = premRemote();
        $mallory = premRemote('peer.example', 'mallory');
        $root = premRoot($bob);
        $locked = premRootNote($bob, '1', [
            'content' => '<p>Comments closed.</p>',
            'interactionPolicy' => premPolicy($bob, [$bob->remote_url]),
        ]);
        $update = ['@context' => GatedFederationService::CONTEXT, 'id' => $locked['id'].'#updates/1', 'type' => 'Update', 'actor' => $bob->remote_url, 'object' => $locked];

        expect(premProcess($update, $mallory))->toBeTrue()
            ->and(premConversation($root)->isLocked())->toBeFalse();

        expect(premProcess($update, $bob))->toBeTrue()
            ->and(premConversation($root)->isLocked())->toBeTrue()
            ->and($root->fresh()->caption)->toBe('Comments closed.');
    });

    it('ends the conversation when the root is deleted', function () {
        $bob = premRemote();
        $root = premRoot($bob);

        (new RemoteStatusDelete($root))->handle();

        expect(GatedConversation::count())->toBe(0);
    });
});

describe('our users commenting on them', function () {
    it('keeps the comment waiting and sends a ReplyRequest to the owner alone', function () {
        $bob = premRemote();
        $carol = premUser();
        Follower::create(['profile_id' => $carol->profile_id, 'following_id' => $bob->id]);
        $root = premRoot($bob);
        $conversation = premConversation($root);

        $comment = premLocalComment($carol, $root);
        $gated = GatedComment::where('status_id', $comment->id)->firstOrFail();

        expect($gated->isPending())->toBeTrue()
            ->and($comment->scope)->toBe(GatedConversationService::SCOPE)
            ->and(Notification::where('action', GatedConversationService::REQUEST_ACTION)->exists())->toBeFalse();

        (new StatusActivityPubDeliver($comment))->handle();

        premSent('ReplyRequest', fn (array $activity, $job) => $job->toProfileId() === (int) $bob->id
            && $activity['object'] === $root->object_url
            && $activity['to'] === $bob->remote_url
            && $activity['instrument']['type'] === 'GatedNote'
            && $activity['instrument']['inReplyTo'] === $root->object_url
            && $activity['instrument']['context'] === $conversation->container_url
            && $activity['instrument']['cc'] === $conversation->audience['cc']
            && $activity['id'] === $carol->profile->permalink('#gated/requests/'.$gated->id));

        expect($gated->fresh()->request_url)->toBe($carol->profile->permalink('#gated/requests/'.$gated->id));
    });

    it('keeps a new comment waiting before it is reloaded from the database', function () {
        $bob = premRemote();
        $carol = premUser();
        $root = premRoot($bob);

        $comment = new Status;
        $comment->forceFill([
            'profile_id' => $carol->profile_id,
            'caption' => 'Lovely light.',
            'in_reply_to_id' => $root->id,
            'in_reply_to_profile_id' => $root->profile_id,
            'scope' => GatedConversationService::SCOPE,
            'visibility' => GatedConversationService::VISIBILITY,
            'type' => 'text',
            'rendered' => '',
        ]);
        $comment->save();

        $gated = GatedConversationService::record(
            GatedConversationService::present(premConversation($root)),
            $root,
            $comment,
            GatedConversationService::YES
        );

        expect($gated->isPending())->toBeTrue()
            ->and(premConversation($root)->comments_count)->toBe(0);
    });

    it('sends requests that never went out', function () {
        $bob = premRemote();
        $carol = premUser();
        $root = premRoot($bob);
        $waiting = collect(['First.', 'Second.'])
            ->map(fn (string $text) => GatedComment::where('status_id', premLocalComment($carol, $root, $text)->id)->firstOrFail());

        expect(GatedRemoteService::resendUnsent())->toBe(2);

        foreach ($waiting as $gated) {
            $gated->refresh();

            expect($gated->isPending())->toBeTrue()
                ->and($gated->request_url)->toBe($carol->profile->permalink('#gated/requests/'.$gated->id));

            premSent('ReplyRequest', fn (array $activity) => $activity['id'] === $gated->request_url
                && $activity['instrument'] === $gated->payload);
        }

        expect(GatedRemoteService::resendUnsent())->toBe(0);
    });

    it('keeps the stamp on Accept from the owner and admits the comment once it is relayed', function () {
        $bob = premRemote();
        $mallory = premRemote('peer.example', 'mallory');
        $carol = premUser();
        $root = premRoot($bob);
        $comment = premLocalComment($carol, $root);

        (new StatusActivityPubDeliver($comment))->handle();

        $gated = GatedComment::where('status_id', $comment->id)->firstOrFail();
        $stamp = $bob->remote_url.'/reply_authorizations/1';
        $accept = [
            '@context' => GatedFederationService::STAMP_CONTEXT,
            'id' => $bob->remote_url.'#gated/accepts/1',
            'type' => 'Accept',
            'actor' => $bob->remote_url,
            'to' => $carol->profile->permalink(),
            'object' => $gated->request_url,
            'result' => $stamp,
        ];

        premServe([$stamp => [
            'id' => $stamp,
            'type' => 'ReplyAuthorization',
            'attributedTo' => $bob->remote_url,
            'interactingObject' => $gated->object_url,
            'interactionTarget' => $root->object_url,
            'commentRevision' => 1,
            'conversationSequence' => 1,
            'approvedProofValue' => $gated->payload['proof']['proofValue'],
        ]]);

        expect(premProcess($accept, $mallory))->toBeTrue()
            ->and($gated->fresh()->authorization_url)->toBeNull();

        expect(premProcess($accept, $bob))->toBeTrue()
            ->and($gated->fresh()->authorization_url)->toBe($stamp)
            ->and($gated->fresh()->isPending())->toBeTrue();

        premProcess(premRelay('Add', $bob, $root, $gated->payload), $bob);

        expect($gated->fresh()->isAdmitted())->toBeTrue()
            ->and(premConversation($root)->comments_count)->toBe(1)
            ->and(Notification::where('profile_id', $carol->profile_id)->where('action', GatedConversationService::APPROVED_ACTION)->exists())->toBeTrue();
    });

    it('marks the comment declined on Reject', function () {
        $bob = premRemote();
        $carol = premUser();
        $root = premRoot($bob);
        $comment = premLocalComment($carol, $root);

        (new StatusActivityPubDeliver($comment))->handle();

        $gated = GatedComment::where('status_id', $comment->id)->firstOrFail();

        premProcess([
            '@context' => GatedFederationService::STAMP_CONTEXT,
            'id' => $bob->remote_url.'#gated/rejects/1',
            'type' => 'Reject',
            'actor' => $bob->remote_url,
            'to' => $carol->profile->permalink(),
            'object' => $gated->request_url,
        ], $bob);

        expect($gated->fresh()->state)->toBe(GatedComment::STATE_DECLINED);
    });

    it('sends edits and deletes of the comment to the owner alone', function () {
        $bob = premRemote();
        $carol = premUser();
        $root = premRoot($bob);
        $comment = premLocalComment($carol, $root);

        (new StatusActivityPubDeliver($comment))->handle();
        $this->putJson("/api/v1/statuses/{$comment->id}", ['status' => 'Lovely evening light.'])->assertOk();

        premSent('Update', fn (array $activity, $job) => $job->toProfileId() === (int) $bob->id
            && $activity['object']['id'] === $comment->url()
            && $activity['object']['type'] === 'GatedNote'
            && $activity['object']['commentRevision'] === 2
            && str_contains($activity['object']['content'], 'Lovely evening light.'));

        $delivery = GatedFederationService::deletion($comment->fresh(), $carol->profile);

        expect($delivery['inboxes'])->toBe(['https://peer.example/inbox'])
            ->and($delivery['activity']['type'])->toBe('Delete')
            ->and($delivery['activity']['to'])->toBe([$bob->remote_url])
            ->and($delivery['activity']['object'])->toBe($comment->url())
            ->and($delivery['activity']['target'])->toBe(premConversation($root)->container_url);
    });

    it('serves the comment to the owner while it waits and to other servers once admitted', function () {
        $bob = premRemote(keys: true);
        $dana = premRemote('other.example', 'dana', true);
        $carol = premUser();
        $root = premRoot($bob);
        $comment = premLocalComment($carol, $root);
        $path = (string) parse_url($comment->url(), PHP_URL_PATH);

        (new StatusActivityPubDeliver($comment))->handle();
        Auth::forgetGuards();
        Auth::shouldUse('web');

        $gated = GatedComment::where('status_id', $comment->id)->firstOrFail();

        premFetch($this, $bob, $path)->assertOk()->assertExactJson($gated->payload);
        premFetch($this, $dana, $path)->assertNotFound();

        premProcess(premRelay('Add', $bob, $root, $gated->payload), $bob);

        premFetch($this, $dana, $path)->assertOk()->assertExactJson($gated->payload);
    });

    it('sends likes on the post and its comments to the owner only', function () {
        $bob = premRemote();
        $dana = premRemote('other.example', 'dana');
        $carol = premUser();
        $root = premRoot($bob);

        premProcess(premRelay('Add', $bob, $root, premRemoteNote($dana, $root, '7')), $bob);

        $comment = Status::where('object_url', $dana->remote_url.'/comments/7')->firstOrFail();

        foreach ([$root, $comment] as $status) {
            GatedLikeService::deliver(Like::create(['profile_id' => $carol->profile_id, 'status_id' => $status->id]));

            premSent('Like', fn (array $activity, $job) => $job->toProfileId() === (int) $bob->id
                && $activity['to'] === $bob->remote_url
                && $activity['object'] === $status->object_url);
        }

        Queue::assertPushed(DeliverGatedActivity::class, 2);
    });
});

describe('relays from the owner', function () {
    it('stores a comment from another server without asking that server', function () {
        $bob = premRemote();
        $dana = premRemote('other.example', 'dana');
        $root = premRoot($bob);
        $note = premRemoteNote($dana, $root, '1');

        expect(premProcess(premRelay('Add', $bob, $root, $note), $bob))->toBeTrue();

        $gated = GatedComment::where('object_url', $note['id'])->firstOrFail();
        $comment = Status::findOrFail($gated->status_id);

        expect($gated->isAdmitted())->toBeTrue()
            ->and($comment->scope)->toBe(GatedConversationService::SCOPE)
            ->and((int) $comment->profile_id)->toBe((int) $dana->id)
            ->and((int) $comment->in_reply_to_id)->toBe((int) $root->id)
            ->and(premConversation($root)->comments_count)->toBe(1);
        Http::assertNothingSent();
    });

    it('does not trust an unsigned or changed comment, even from the owner\'s own server', function () {
        $bob = premRemote();
        $erin = premRemote('peer.example', 'erin');
        $root = premRoot($bob);
        $note = premRemoteNote($erin, $root, '2');

        premProcess(premRelay('Add', $bob, $root, ['content' => '<p>Changed.</p>'] + $note), $bob);
        premProcess(premRelay('Add', $bob, $root, array_diff_key($note, ['proof' => true])), $bob);
        expect(GatedComment::count())->toBe(0);

        premProcess(premRelay('Add', $bob, $root, $note), $bob);
        expect(GatedComment::where('profile_id', $erin->id)->first()?->isAdmitted())->toBeTrue();
        Http::assertNothingSent();
    });

    it('holds back a comment until the conversation has been loaded and checks the container later', function () {
        $bob = premRemote();
        $dana = premRemote('other.example', 'dana');
        $root = premRoot($bob);
        $conversation = premConversation($root);
        $conversation->update(['synced_at' => null]);

        premProcess(premRelay('Add', $bob, $root, premRemoteNote($dana, $root, '3')), $bob);

        expect(GatedComment::count())->toBe(0)
            ->and(Cache::has(GatedRemoteService::SYNC_LOCK.$conversation->id))->toBeTrue();
        Queue::assertPushed(SyncGatedContainer::class);
    });

    it('drops a comment on Remove and ignores an Add older than the Remove', function () {
        $bob = premRemote();
        $erin = premRemote('peer.example', 'erin');
        $root = premRoot($bob);
        $note = premRemoteNote($erin, $root, '4');

        premProcess(premRelay('Add', $bob, $root, $note, 1), $bob);
        premProcess(premRelay('Remove', $bob, $root, $note['id'], 3), $bob);

        $gated = GatedComment::where('object_url', $note['id'])->firstOrFail();

        expect($gated->state)->toBe(GatedComment::STATE_REMOVED)
            ->and($gated->status_id)->toBeNull();
        Queue::assertPushed(RemoteStatusDelete::class);

        premProcess(premRelay('Add', $bob, $root, $note, 2), $bob);

        expect($gated->fresh()->state)->toBe(GatedComment::STATE_REMOVED);
    });

    it('confirms our own comment when the owner relays it', function () {
        $bob = premRemote();
        $carol = premUser();
        $root = premRoot($bob);
        $comment = premLocalComment($carol, $root);

        (new StatusActivityPubDeliver($comment))->handle();

        $gated = GatedComment::where('status_id', $comment->id)->firstOrFail();

        premProcess(premRelay('Add', $bob, $root, $gated->payload, 9), $bob);

        expect($gated->fresh()->isAdmitted())->toBeTrue()
            ->and($gated->fresh()->authorization_url)->toBe($bob->remote_url.'/reply_authorizations/9');
    });

    it('ignores relays that are not from the owner', function () {
        $bob = premRemote();
        $erin = premRemote('peer.example', 'erin');
        $root = premRoot($bob);

        $add = premRelay('Add', $bob, $root, premRemoteNote($erin, $root, '5'));
        $add['actor'] = $erin->remote_url;

        expect(premProcess($add, $erin))->toBeTrue()
            ->and(GatedComment::count())->toBe(0);
    });

    it('lets the owner relay a comment written on another server through the inbox checks', function () {
        $bob = premRemote();
        $root = premRoot($bob);
        $dana = premRemote('other.example', 'dana');

        expect(InboxValidator::relaysGatedComment(premRelay('Add', $bob, $root, premRemoteNote($dana, $root, '6'))))->toBeTrue()
            ->and(InboxValidator::relaysGatedComment(premCreate($bob, premRemoteNote($dana, $root, '6'))))->toBeFalse();
    });
});

describe('container sync', function () {
    it('adds comments it missed and removes ones that are gone, but not ones relayed since', function () {
        $bob = premRemote();
        $dana = premRemote('other.example', 'dana');
        $erin = premRemote('peer.example', 'erin');
        $note = premRootNote($bob);
        $root = premRoot($bob, '1', $note);
        $gone = premRemoteNote($erin, $root, '8');
        $recent = premRemoteNote($erin, $root, '11');
        $missed = premRemoteNote($dana, $root, '9');

        premProcess(premRelay('Add', $bob, $root, $gone, 1), $bob);
        premProcess(premRelay('Add', $bob, $root, $recent, 5), $bob);
        premConversation($root)->update(['synced_at' => null]);
        premServe([$note['id'] => $note, $note['context'] => premContainer($root, $bob, 3, [$missed])]);

        GatedRemoteService::sync(premConversation($root));

        expect(GatedComment::where('object_url', $missed['id'])->first()?->isAdmitted())->toBeTrue()
            ->and(GatedComment::where('object_url', $gone['id'])->first()->state)->toBe(GatedComment::STATE_REMOVED)
            ->and(GatedComment::where('object_url', $recent['id'])->first()->isAdmitted())->toBeTrue()
            ->and(premConversation($root)->synced_at)->not->toBeNull();
    });

    it('leaves comments alone when the container is not the owner\'s', function () {
        $bob = premRemote();
        $erin = premRemote('peer.example', 'erin');
        $rootNote = premRootNote($bob);
        $root = premRoot($bob, '1', $rootNote);
        $note = premRemoteNote($erin, $root, '10');

        premProcess(premRelay('Add', $bob, $root, $note), $bob);
        premServe([$rootNote['id'] => $rootNote, $rootNote['context'] => premContainer($root, $erin, 3, [])]);

        GatedRemoteService::sync(premConversation($root));

        expect(GatedComment::where('object_url', $note['id'])->first()->isAdmitted())->toBeTrue()
            ->and(premConversation($root)->conversation_sequence)->toBe(0);
        Http::assertSentCount(2);
    });
});

describe('search', function () {
    it('finds a protected post on another server by its link', function () {
        $bob = premRemote();
        $note = premRootNote($bob, '9');
        premSeedFetch($note['id'], ['@context' => GatedFederationService::CONTEXT, ...$note]);

        Passport::actingAs(premUser(), ['read']);
        $this->getJson('/api/v2/search?q='.urlencode($note['id']).'&resolve=1&_pe=1')
            ->assertOk()
            ->assertJsonCount(1, 'statuses')
            ->assertJsonPath('statuses.0.visibility', 'public');

        $root = Status::where('object_url', $note['id'])->firstOrFail();

        expect(premConversation($root)->container_url)->toBe($note['context'])
            ->and(GatedConversationService::isProtected($root->id))->toBeTrue();
    });

    it('finds a protected post that is already here by its id', function () {
        $bob = premRemote();
        $root = premRoot($bob, '9');
        $id = $root->object_url;
        premSeedFetch($id.'?from=search', ['@context' => GatedFederationService::CONTEXT, ...premRootNote($bob, '9')]);

        Passport::actingAs(premUser(), ['read']);
        $this->getJson('/api/v2/search?q='.urlencode($id.'?from=search').'&resolve=1&_pe=1')
            ->assertOk()
            ->assertJsonPath('statuses.0.id', (string) $root->id);

        expect(Status::where('object_url', $id)->count())->toBe(1);
    });

    it('ignores a protected post served from a host other than its own', function () {
        $bob = premRemote();
        $note = premRootNote($bob, '9');
        $mirror = 'https://other.example/p/bob/9';
        premSeedFetch($mirror, ['@context' => GatedFederationService::CONTEXT, ...$note]);

        Passport::actingAs(premUser(), ['read']);
        $this->getJson('/api/v2/search?q='.urlencode($mirror).'&resolve=1&_pe=1')
            ->assertOk()
            ->assertJsonCount(0, 'statuses');

        expect(Status::where('object_url', $note['id'])->exists())->toBeFalse();
    });

    it('ignores protected comments', function () {
        $bob = premRemote();
        $root = premRoot($bob, '9');
        $comment = premRemoteNote(premRemote('other.example', 'cara'), $root, '9/c/1');
        premSeedFetch($comment['id'], ['@context' => GatedFederationService::CONTEXT, ...$comment]);

        Passport::actingAs(premUser(), ['read']);
        $this->getJson('/api/v2/search?q='.urlencode($comment['id']).'&resolve=1&_pe=1')
            ->assertOk()
            ->assertJsonCount(0, 'statuses');
    });
});
