<?php

use App\Federation\Handlers\GatedInboxHandler;
use App\Jobs\Federation\DeliverActivityChunk;
use App\Jobs\Federation\DeliverGatedActivity;
use App\Jobs\StatusPipeline\RemoteStatusDelete;
use App\Jobs\StatusPipeline\StatusActivityPubDeliver;
use App\Jobs\StatusPipeline\StatusTagsPipeline;
use App\Models\Follower;
use App\Models\GatedBlock;
use App\Models\GatedComment;
use App\Models\GatedConversation;
use App\Models\Instance;
use App\Models\Like;
use App\Models\Notification;
use App\Models\Profile;
use App\Models\Status;
use App\Models\User;
use App\Services\Federation\CapabilityService;
use App\Services\Federation\GatedFederationService;
use App\Services\Federation\GatedProofService;
use App\Services\GatedConversationService;
use App\Util\ActivityPub\Helpers;
use App\Util\ActivityPub\Inbox;
use App\Util\ActivityPub\Signatures\Rfc9421;
use App\Util\ActivityPub\Signatures\SigningKey;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;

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

    pfedSeedHosts();
});

function pfedUser(): User
{
    $user = User::factory()->create();
    $user->refresh();

    return $user;
}

function pfedRoot(User $owner, string $policy = 'followers'): Status
{
    $root = Status::factory()->photo()->create(['profile_id' => $owner->profile_id, 'local' => true]);

    GatedConversationService::protect($root, $policy, false, false);

    return $root->fresh();
}

function pfedSeedHosts(array $hosts = ['peer.example', 'other.example', 'mastodon.example']): void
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

function pfedSupports(string ...$domains): void
{
    foreach ($domains as $domain) {
        Instance::create([
            'domain' => $domain,
            'software' => 'pixelfed',
            'capabilities' => ['implements' => [CapabilityService::GATED_CONVERSATIONS]],
        ]);
    }
}

function pfedRemote(string $domain = 'peer.example', string $username = 'bob', bool $keys = false): Profile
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
        Cache::put('pfed:private:'.$actor, $private, 3600);
    }

    $profile = Profile::factory()->remote()->create($attributes);
    $profile->forceFill(['created_at' => now()->subYear()])->saveQuietly();

    return $profile->fresh();
}

function pfedFetch($test, Profile $signer, string $path)
{
    $url = rtrim(config('app.url'), '/').$path;
    $key = new SigningKey($signer->key_id, Cache::get('pfed:private:'.$signer->remote_url));
    $headers = Rfc9421::sign($key, 'GET', $url, [], ['@method', '@target-uri']);

    return $test->call('GET', $url, [], [], [], [
        'HTTP_ACCEPT' => 'application/activity+json',
        'HTTP_SIGNATURE_INPUT' => $headers['Signature-Input'],
        'HTTP_SIGNATURE' => $headers['Signature'],
    ]);
}

function pfedPath(Status $status): string
{
    return (string) parse_url($status->url(), PHP_URL_PATH);
}

function pfedComment(Status $root, Profile $author, int $state = GatedComment::STATE_ADMITTED): Status
{
    return gatedLocalComment($root, $author, $state === GatedComment::STATE_ADMITTED);
}

function pfedNote(Profile $author, Status $root, string $path, array $overrides = []): array
{
    return gatedSign(array_merge([
        'id' => $author->remote_url.'/comments/'.$path,
        'type' => 'GatedNote',
        'attributedTo' => $author->remote_url,
        'inReplyTo' => $root->url(),
        'context' => GatedFederationService::containerUrl($root),
        'to' => GatedFederationService::audience($root, 'to'),
        'cc' => GatedFederationService::audience($root, 'cc'),
        'published' => now()->subMinute()->toAtomString(),
        'content' => '<p>Beautiful light in this one.</p>',
        'commentRevision' => 1,
    ], $overrides), $author);
}

function pfedRequest(Profile $author, Status $root, string $path, array $overrides = []): array
{
    return [
        '@context' => GatedFederationService::CONTEXT,
        'id' => $author->remote_url.'/requests/'.$path,
        'type' => 'ReplyRequest',
        'actor' => $author->remote_url,
        'to' => $root->profile->permalink(),
        'object' => $root->url(),
        'instrument' => pfedNote($author, $root, $path, $overrides),
    ];
}

function pfedProcess(array $payload, ?Profile $signer): bool
{
    return GatedInboxHandler::process($payload, fn () => $signer);
}

function pfedJob(string $type): string
{
    return in_array($type, ['Accept', 'Reject'], true) ? DeliverGatedActivity::class : DeliverActivityChunk::class;
}

function pfedPushed(string $type, ?callable $check = null): void
{
    Queue::assertPushed(
        pfedJob($type),
        fn ($job) => ($job->activity()['type'] ?? null) === $type && ($check === null || $check($job->activity(), $job))
    );
}

function pfedNotPushed(string $type): void
{
    Queue::assertNotPushed(
        pfedJob($type),
        fn ($job) => ($job->activity()['type'] ?? null) === $type
    );
}

function pfedFollow(Profile $follower, User $owner): void
{
    Follower::create(['profile_id' => $follower->id, 'following_id' => $owner->profile_id]);
}

function pfedOnlyStrings(mixed $context): bool
{
    return collect((array) $context)->every(fn ($item) => is_string($item));
}

describe('serving gated objects', function () {
    it('serves a protected root as a GatedNote to signed requests only', function () {
        $owner = pfedUser();
        $root = pfedRoot($owner);
        $bob = pfedRemote(keys: true);

        $this->getJson(pfedPath($root), ['Accept' => 'application/activity+json'])->assertUnauthorized();

        $response = pfedFetch($this, $bob, pfedPath($root))->assertOk();
        $object = $response->json();

        expect($object['type'])->toBe('GatedNote')
            ->and($object['id'])->toBe($root->url())
            ->and($object['context'])->toBe(GatedFederationService::containerUrl($root))
            ->and($object['interactionPolicy']['canReply']['automaticApproval'])->toBe([$owner->profile->permalink('/followers')])
            ->and($object['interactionPolicy']['canReply']['manualApproval'])->toBe([GatedFederationService::PUBLIC])
            ->and($object['interactionPolicy']['canAnnounce']['automaticApproval'])->toBe([$owner->profile->permalink()])
            ->and(pfedOnlyStrings($object['@context']))->toBeTrue()
            ->and(array_intersect_key($object, array_flip(['inReplyTo', 'commentsEnabled', 'capabilities', 'replies'])))->toBe([])
            ->and($response->headers->get('Cache-Control'))->toContain('private');
    });

    it('serves an admitted comment as its author signed it, and nothing that is waiting', function () {
        $owner = pfedUser();
        $carol = pfedUser();
        $root = pfedRoot($owner);
        $bob = pfedRemote(keys: true);
        $admitted = pfedComment($root, $carol->profile);
        $waiting = pfedComment($root, $carol->profile, GatedComment::STATE_PENDING);

        $object = pfedFetch($this, $bob, pfedPath($admitted))->assertOk()->json();

        expect($object['type'])->toBe('GatedNote')
            ->and($object['inReplyTo'])->toBe($root->url())
            ->and($object['context'])->toBe(GatedFederationService::containerUrl($root))
            ->and($object['to'])->toBe(GatedFederationService::audience($root, 'to'))
            ->and($object['cc'])->toBe(GatedFederationService::audience($root, 'cc'))
            ->and($object['commentRevision'])->toBe(1)
            ->and($object)->not->toHaveKey('replyAuthorization')
            ->and(GatedProofService::verify($object, $carol->profile))->toBeTrue();

        pfedFetch($this, $bob, pfedPath($waiting))->assertNotFound();
    });

    it('lists admitted comments in the container, newest admission first', function () {
        $owner = pfedUser();
        $carol = pfedUser();
        $root = pfedRoot($owner);
        $bob = pfedRemote(keys: true);

        $first = pfedComment($root, $carol->profile);
        $second = pfedComment($root, $owner->profile);
        pfedComment($root, $carol->profile, GatedComment::STATE_PENDING);

        $container = pfedFetch($this, $bob, pfedPath($root).'/context')->assertOk()->json();

        expect($container['type'])->toBe('OrderedCollection')
            ->and($container['attributedTo'])->toBe($owner->profile->permalink())
            ->and($container['totalItems'])->toBe(2)
            ->and($container['conversationSequence'])->toBe(2)
            ->and(array_column($container['first']['orderedItems'], 'id'))->toBe([$second->url(), $first->url()]);
    });

    it('serves the stamp while the comment is admitted and answers 410 once it is removed', function () {
        $owner = pfedUser();
        $carol = pfedUser();
        $root = pfedRoot($owner);
        $bob = pfedRemote(keys: true);
        $comment = pfedComment($root, $carol->profile);
        $gated = GatedComment::where('status_id', $comment->id)->first();
        $path = '/users/'.$owner->username.'/reply_authorizations/'.$gated->id.'/1';

        $stamp = pfedFetch($this, $bob, $path)->assertOk()->json();

        expect($stamp['type'])->toBe('ReplyAuthorization')
            ->and($stamp['attributedTo'])->toBe($owner->profile->permalink())
            ->and($stamp['interactingObject'])->toBe($comment->url())
            ->and($stamp['interactionTarget'])->toBe($root->url())
            ->and($stamp['commentRevision'])->toBe(1)
            ->and($stamp['approvedProofValue'])->toBe($gated->payload['proof']['proofValue']);

        GatedConversationService::remove($gated->fresh(), $owner->profile);

        pfedFetch($this, $bob, $path)->assertStatus(410);
    });

    it('hides the root, the container and stamps from blocked servers', function () {
        $owner = pfedUser();
        $carol = pfedUser();
        $root = pfedRoot($owner);
        $bob = pfedRemote(keys: true);
        $comment = pfedComment($root, $carol->profile);
        $gated = GatedComment::where('status_id', $comment->id)->first();

        GatedBlock::create(['owner_profile_id' => $owner->profile_id, 'target_domain' => 'peer.example']);

        pfedFetch($this, $bob, pfedPath($root))->assertNotFound();
        pfedFetch($this, $bob, pfedPath($root).'/context')->assertNotFound();
        pfedFetch($this, $bob, '/users/'.$owner->username.'/reply_authorizations/'.$gated->id.'/1')->assertNotFound();
    });
});

describe('delivering protected posts', function () {
    it('sends Create(GatedNote) only to followers on servers that implement it', function () {
        $owner = pfedUser();
        pfedSupports('peer.example');
        Instance::create(['domain' => 'mastodon.example', 'software' => 'mastodon']);

        pfedFollow(pfedRemote('peer.example'), $owner);
        pfedFollow(pfedRemote('mastodon.example'), $owner);

        $root = pfedRoot($owner);

        (new StatusActivityPubDeliver($root))->handle();

        pfedPushed('Create', fn (array $activity, $job) => $job->inboxes() === ['https://peer.example/inbox']
            && $activity['object']['type'] === 'GatedNote'
            && pfedOnlyStrings($activity['@context']));
    });

    it('relays an admitted comment with Add and its removal with Remove', function () {
        $owner = pfedUser();
        $carol = pfedUser();
        pfedSupports('peer.example');
        pfedFollow(pfedRemote('peer.example'), $owner);

        $root = pfedRoot($owner);
        pfedFollow($carol->profile, $owner);
        $comment = pfedComment($root, $carol->profile);
        $gated = GatedComment::where('status_id', $comment->id)->first();

        pfedNotPushed('Add');

        (new StatusActivityPubDeliver($comment))->handle();

        pfedPushed('Add', fn (array $activity) => $activity['target'] === GatedFederationService::containerUrl($root)
            && $activity['object']['id'] === $comment->url()
            && $activity['object']['type'] === 'GatedNote'
            && $activity['replyAuthorization'] === $gated->authorization_url
            && $activity['conversationSequence'] === 1
            && isset($activity['published']));

        GatedConversationService::remove($gated->fresh(), $owner->profile);

        pfedPushed('Remove', fn (array $activity) => $activity['object'] === $comment->url()
            && $activity['target'] === GatedFederationService::containerUrl($root));
    });

    it('sends Update of the root when the owner locks comments', function () {
        $owner = pfedUser();
        pfedSupports('peer.example');
        pfedFollow(pfedRemote('peer.example'), $owner);

        $root = pfedRoot($owner);

        GatedConversationService::updateSettings(GatedConversation::where('status_id', $root->id)->first(), ['locked' => true]);

        pfedPushed('Update', fn (array $activity) => $activity['object']['type'] === 'GatedNote'
            && $activity['object']['interactionPolicy']['canReply'] === [
                'automaticApproval' => [$owner->profile->permalink()],
            ]);
    });

    it('sends the Delete of a root to followers and to every server that commented', function () {
        $owner = pfedUser();
        pfedSupports('peer.example', 'other.example');
        pfedFollow(pfedRemote('peer.example'), $owner);

        $root = pfedRoot($owner);
        $dana = pfedRemote('other.example', 'dana');
        pfedProcess(pfedRequest($dana, $root, '1'), $dana);
        GatedConversationService::approve(GatedComment::where('profile_id', $dana->id)->sole(), $owner->profile);

        $delivery = GatedFederationService::deletion($root, $owner->profile);

        expect($delivery['activity']['type'])->toBe('Delete')
            ->and($delivery['activity']['object']['id'])->toBe($root->url())
            ->and($delivery['inboxes'])->toEqualCanonicalizing(['https://peer.example/inbox', 'https://other.example/inbox', $dana->inbox_url]);
    });
});

describe('reply requests', function () {
    it('admits a follower at once, answers with Accept and relays the comment as received', function () {
        $owner = pfedUser();
        $root = pfedRoot($owner);
        $bob = pfedRemote();
        pfedFollow($bob, $owner);

        $payload = pfedRequest($bob, $root, '9');

        expect(pfedProcess($payload, $bob))->toBeTrue();

        $gated = GatedComment::where('object_url', $payload['instrument']['id'])->first();
        $comment = Status::find($gated->status_id);

        expect($gated->isAdmitted())->toBeTrue()
            ->and($gated->request_url)->toBe($payload['id'])
            ->and($comment->scope)->toBe(GatedConversationService::SCOPE)
            ->and($comment->visibility)->toBe(GatedConversationService::VISIBILITY)
            ->and((bool) $comment->local)->toBeFalse()
            ->and((int) $comment->in_reply_to_id)->toBe((int) $root->id)
            ->and($comment->caption)->toBe('Beautiful light in this one.');

        pfedPushed('Accept', fn (array $activity) => $activity['object'] === $payload['id']
            && $activity['result'] === $owner->profile->permalink('/reply_authorizations/'.$gated->id.'/1'));
        pfedPushed('Add', fn (array $activity, $job) => $activity['object'] === $payload['instrument']
            && in_array($bob->inbox_url, $job->inboxes(), true));
        Queue::assertPushed(StatusTagsPipeline::class);
    });

    it('holds a stranger for review, notifies the owner and accepts on approval', function () {
        $owner = pfedUser();
        $root = pfedRoot($owner);
        $bob = pfedRemote();

        pfedProcess(pfedRequest($bob, $root, '10'), $bob);

        $gated = GatedComment::where('profile_id', $bob->id)->first();

        expect($gated->isPending())->toBeTrue()
            ->and(Notification::where('profile_id', $owner->profile_id)->where('action', GatedConversationService::REQUEST_ACTION)->exists())->toBeTrue();

        pfedNotPushed('Accept');

        expect(GatedConversationService::approve($gated, $owner->profile))->toBeTrue();

        pfedPushed('Accept');
        pfedPushed('Add');
    });

    it('answers a decline with Reject and stays silent for blocked actors', function () {
        $owner = pfedUser();
        $root = pfedRoot($owner, 'mentioned');
        $bob = pfedRemote();

        pfedProcess(pfedRequest($bob, $root, '11'), $bob);

        pfedPushed('Reject', fn (array $activity) => $activity['object'] === $bob->remote_url.'/requests/11');
        expect(GatedComment::count())->toBe(0);

        $quiet = pfedRemote('peer.example', 'quiet');
        GatedBlock::create(['owner_profile_id' => $owner->profile_id, 'target_profile_id' => $quiet->id]);

        pfedProcess(pfedRequest($quiet, $root, '12'), $quiet);

        Queue::assertNotPushed(DeliverGatedActivity::class, fn ($job) => $job->toProfileId() === (int) $quiet->id);
        expect(GatedComment::count())->toBe(0);
    });

    it('declines a held comment with Reject and drops the copy it kept', function () {
        $owner = pfedUser();
        $root = pfedRoot($owner);
        $bob = pfedRemote();

        pfedProcess(pfedRequest($bob, $root, '13'), $bob);

        $gated = GatedComment::where('profile_id', $bob->id)->first();

        GatedConversationService::decline($gated, $owner->profile);

        pfedPushed('Reject');
        Queue::assertPushed(RemoteStatusDelete::class);

        expect($gated->fresh()->status_id)->toBeNull()
            ->and($gated->fresh()->payload)->toBeNull();
    });

    it('ignores requests that are not signed by their actor or use prefixed or IRI types', function () {
        $owner = pfedUser();
        $root = pfedRoot($owner, 'anyone');
        $bob = pfedRemote();
        $mallory = pfedRemote('peer.example', 'mallory');

        pfedProcess(pfedRequest($bob, $root, '14'), $mallory);

        $prefixed = pfedRequest($bob, $root, '15');
        $prefixed['type'] = 'gts:ReplyRequest';

        expect(pfedProcess($prefixed, $bob))->toBeFalse();

        pfedProcess(pfedRequest($bob, $root, '16', ['type' => 'https://w3id.org/fep/3a95#GatedNote']), $bob);

        expect(GatedComment::count())->toBe(0);
        Queue::assertNotPushed(DeliverGatedActivity::class);
    });

    it('ignores a comment that changes the audience or points at another conversation', function () {
        $owner = pfedUser();
        $root = pfedRoot($owner, 'anyone');
        $bob = pfedRemote();

        pfedProcess(pfedRequest($bob, $root, '17', ['cc' => [$bob->remote_url.'/followers']]), $bob);
        pfedProcess(pfedRequest($bob, $root, '18', ['context' => 'https://peer.example/p/bob/1/context']), $bob);

        expect(GatedComment::count())->toBe(0);
        Queue::assertNotPushed(DeliverGatedActivity::class);
    });

    it('answers a repeated request again without storing the comment twice', function () {
        $owner = pfedUser();
        $root = pfedRoot($owner);
        $bob = pfedRemote();
        pfedFollow($bob, $owner);
        $payload = pfedRequest($bob, $root, '19');

        pfedProcess($payload, $bob);
        pfedProcess($payload, $bob);

        expect(GatedComment::count())->toBe(1);
        Queue::assertPushed(DeliverGatedActivity::class, 2);
    });

    it('applies an edit from the commenter and relays the new version', function () {
        $owner = pfedUser();
        $root = pfedRoot($owner);
        $bob = pfedRemote();
        pfedFollow($bob, $owner);
        $payload = pfedRequest($bob, $root, '20');

        pfedProcess($payload, $bob);

        $edited = gatedSign([...$payload['instrument'], 'content' => '<p>Even better light.</p>', 'updated' => now()->toAtomString(), 'commentRevision' => 2], $bob);

        expect(pfedProcess([
            '@context' => GatedFederationService::CONTEXT,
            'id' => $edited['id'].'#updates/1',
            'type' => 'Update',
            'actor' => $bob->remote_url,
            'to' => $owner->profile->permalink(),
            'object' => $edited,
        ], $bob))->toBeTrue();

        $gated = GatedComment::where('profile_id', $bob->id)->first();

        expect(Status::find($gated->status_id)->caption)->toBe('Even better light.')
            ->and($gated->payload['content'])->toBe('<p>Even better light.</p>');

        pfedPushed('Add', fn (array $activity) => ($activity['object']['content'] ?? null) === '<p>Even better light.</p>');
    });

    it('withdraws a comment its author deletes and relays the removal', function () {
        $owner = pfedUser();
        $root = pfedRoot($owner);
        $bob = pfedRemote();
        $mallory = pfedRemote('peer.example', 'mallory');
        pfedFollow($bob, $owner);
        $payload = pfedRequest($bob, $root, '21');

        pfedProcess($payload, $bob);

        $gated = GatedComment::where('profile_id', $bob->id)->first();

        expect((int) $root->fresh()->reply_count)->toBe(1);

        $delete = [
            '@context' => 'https://www.w3.org/ns/activitystreams',
            'id' => $payload['instrument']['id'].'#delete',
            'type' => 'Delete',
            'actor' => $bob->remote_url,
            'to' => [$owner->profile->permalink()],
            'object' => $payload['instrument']['id'],
            'target' => GatedFederationService::containerUrl($root),
        ];

        expect(pfedProcess($delete, $mallory))->toBeTrue();
        Queue::assertNotPushed(RemoteStatusDelete::class);

        expect(pfedProcess($delete, $bob))->toBeTrue();
        Queue::assertPushed(RemoteStatusDelete::class);

        expect($gated->fresh()->state)->toBe(GatedComment::STATE_WITHDRAWN)
            ->and((int) $root->fresh()->reply_count)->toBe(0);

        pfedPushed('Remove', fn (array $activity) => $activity['object'] === $payload['instrument']['id']);
    });

    it('removes a remote comment, relays the removal and drops the copy it kept', function () {
        $owner = pfedUser();
        $root = pfedRoot($owner);
        $bob = pfedRemote();
        pfedFollow($bob, $owner);

        pfedProcess(pfedRequest($bob, $root, '22'), $bob);

        $gated = GatedComment::where('profile_id', $bob->id)->first();

        expect(GatedConversationService::remove($gated, $owner->profile))->toBeTrue();

        pfedPushed('Remove');
        Queue::assertPushed(RemoteStatusDelete::class);

        expect($gated->fresh()->state)->toBe(GatedComment::STATE_REMOVED)
            ->and($gated->fresh()->status_id)->toBeNull();
    });
});

describe('likes on protected conversations', function () {
    it('counts likes on admitted comments only', function () {
        $owner = pfedUser();
        $carol = pfedUser();
        $root = pfedRoot($owner);
        $bob = pfedRemote();
        $admitted = pfedComment($root, $carol->profile);
        $waiting = pfedComment($root, $carol->profile, GatedComment::STATE_PENDING);

        foreach ([$admitted, $waiting] as $index => $comment) {
            (new Inbox(['signature' => ['keyId="'.$bob->key_id.'",algorithm="rsa-sha256",headers="(request-target) host date digest",signature="dGVzdA=="']], null, [
                '@context' => 'https://www.w3.org/ns/activitystreams',
                'id' => $bob->remote_url.'/likes/'.$index,
                'type' => 'Like',
                'actor' => $bob->remote_url,
                'object' => $comment->url(),
            ]))->handle();
        }

        expect(Like::where('status_id', $admitted->id)->where('profile_id', $bob->id)->exists())->toBeTrue()
            ->and(Like::where('status_id', $waiting->id)->exists())->toBeFalse();
    });
});

describe('inbox discards', function () {
    it('drops Add and Remove of gated comments until relays from other servers are handled', function () {
        $owner = pfedUser();
        $carol = pfedUser();
        $root = pfedRoot($owner);
        $bob = pfedRemote();
        $comment = pfedComment($root, $carol->profile);

        expect(pfedProcess([
            'type' => 'Add',
            'actor' => $bob->remote_url,
            'target' => 'https://peer.example/p/bob/1/context',
            'object' => ['id' => $bob->remote_url.'/comments/1', 'type' => 'GatedNote'],
        ], $bob))->toBeTrue()
            ->and(pfedProcess([
                'type' => 'Remove',
                'actor' => $bob->remote_url,
                'target' => 'https://peer.example/p/bob/1/context',
                'object' => $comment->url(),
            ], $bob))->toBeTrue();
    });
});
