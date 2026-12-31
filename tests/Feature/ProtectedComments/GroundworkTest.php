<?php

use App\Federation\Handlers\GatedInboxHandler;
use App\Jobs\Federation\DeliverActivityChunk;
use App\Jobs\InstancePipeline\FetchNodeinfoPipeline;
use App\Jobs\QuotePipeline\DeliverQuoteActivityPipeline;
use App\Jobs\StatusPipeline\StatusActivityPubDeliver;
use App\Models\Circle;
use App\Models\CircleProfile;
use App\Models\Follower;
use App\Models\GatedComment;
use App\Models\GatedConversation;
use App\Models\Instance;
use App\Models\InstanceActor;
use App\Models\Profile;
use App\Models\Status;
use App\Models\User;
use App\Services\ActivityPubFetchService;
use App\Services\CircleService;
use App\Services\Federation\CapabilityService;
use App\Services\Federation\OutboxService;
use App\Services\Federation\ReplyBackfillService;
use App\Services\GatedConversationService;
use App\Util\ActivityPub\Helpers;
use App\Util\ActivityPub\Inbox;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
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

    config([
        'instance.enable_cc' => false,
        'federation.activitypub.enabled' => true,
        'federation.activitypub.outbox' => true,
        'federation.protected_comments.enabled' => true,
        'federation.activitypub.http_signatures.generate_keys' => true,
    ]);
});

function pcgUser(): User
{
    $user = User::factory()->create();
    $user->refresh();

    return $user;
}

function pcgPost(Profile $profile, array $attributes = []): Status
{
    return Status::factory()->photo()->create(array_merge(['profile_id' => $profile->id], $attributes));
}

function pcgProtect(Status $root, array $attributes = []): GatedConversation
{
    return GatedConversation::create(array_merge([
        'status_id' => $root->id,
        'profile_id' => $root->profile_id,
        'reply_policy' => GatedConversation::POLICY_FOLLOWERS,
    ], $attributes));
}

function pcgComment(Status $root, Profile $author, int $state = GatedComment::STATE_ADMITTED): Status
{
    return gatedLocalComment($root, $author, $state === GatedComment::STATE_ADMITTED);
}

function pcgRemote(string $domain = 'remote.example', string $username = 'bob'): Profile
{
    $actor = "https://{$domain}/users/{$username}";

    return Profile::factory()->remote()->create([
        'domain' => $domain,
        'username' => "@{$username}@{$domain}",
        'remote_url' => $actor,
        'key_id' => "{$actor}#main-key",
        'inbox_url' => "{$actor}/inbox",
        'sharedInbox' => "https://{$domain}/inbox",
        'last_fetched_at' => now(),
    ]);
}

function pcgSeedHosts(array $hosts = ['remote.example', 'peer.example']): void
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

function pcgInProduction(callable $fn): mixed
{
    $app = app();
    $previous = $app['env'];
    $app['env'] = 'production';

    try {
        return $fn();
    } finally {
        $app['env'] = $previous;
    }
}

function pcgDeliver(Profile $actor, array $payload): void
{
    $headers = [
        'signature' => ['keyId="'.$actor->key_id.'",algorithm="rsa-sha256",headers="(request-target) host date digest",signature="dGVzdA=="'],
        'date' => [now()->toRfc7231String()],
    ];

    (new Inbox($headers, null, $payload))->handle();
}

function pcgNote(Profile $author, string $path, ?string $inReplyTo, array $overrides = []): array
{
    return array_merge([
        'id' => $author->remote_url.'/statuses/'.$path,
        'type' => 'Note',
        'attributedTo' => $author->remote_url,
        'url' => "https://{$author->domain}/@bob/{$path}",
        'content' => '<p>hello</p>',
        'published' => now()->subMinute()->toAtomString(),
        'inReplyTo' => $inReplyTo,
        'to' => ['https://www.w3.org/ns/activitystreams#Public'],
        'cc' => [$author->remote_url.'/followers'],
    ], $overrides);
}

function pcgCreate(Profile $actor, array $object): array
{
    return [
        '@context' => 'https://www.w3.org/ns/activitystreams',
        'id' => $object['id'].'/activity',
        'type' => 'Create',
        'actor' => $actor->remote_url,
        'object' => $object,
    ];
}

function pcgAnnounce(Profile $actor, string $object, string $path): array
{
    return [
        '@context' => 'https://www.w3.org/ns/activitystreams',
        'id' => $actor->remote_url.'/statuses/'.$path.'/activity',
        'type' => 'Announce',
        'actor' => $actor->remote_url,
        'object' => $object,
        'to' => ['https://www.w3.org/ns/activitystreams#Public'],
    ];
}

function pcgSeedFetch(string $url, array $body): void
{
    $host = strtolower((string) parse_url($url, PHP_URL_HOST));

    Cache::put(
        ActivityPubFetchService::CACHE_KEY.base64_encode($host).':'.hash('sha256', $url),
        json_encode($body),
        450
    );
}

function pcgFakePeer(string $domain, string $software, ?array $actor): void
{
    $links = [
        ['rel' => 'http://nodeinfo.diaspora.software/ns/schema/2.0', 'href' => "https://{$domain}/nodeinfo/2.0"],
    ];

    if ($actor !== null) {
        $links[] = ['rel' => CapabilityService::APPLICATION_REL, 'href' => "https://{$domain}/actor"];
        pcgSeedFetch("https://{$domain}/actor", $actor);
    }

    Http::fake([
        "https://{$domain}/.well-known/nodeinfo" => Http::response(['links' => $links]),
        "https://{$domain}/nodeinfo/2.0" => Http::response([
            'version' => '2.0',
            'software' => ['name' => $software, 'version' => '1.0.0'],
        ]),
    ]);
}

describe('gated scope', function () {
    beforeEach(fn () => Http::fake());

    it('marks comments with the gated scope and keeps visibility at direct', function () {
        $owner = pcgUser();
        $root = pcgPost($owner->profile);
        pcgProtect($root);

        $comment = pcgComment($root, pcgUser()->profile)->fresh();

        expect($comment->scope)->toBe('gated')
            ->and($comment->visibility)->toBe('direct')
            ->and(GatedConversationService::isComment($comment))->toBeTrue();
    });

    it('keeps pending comments and ordinary replies out of the context of a protected post', function () {
        $owner = pcgUser();
        $root = pcgPost($owner->profile, ['reply_count' => 3]);
        pcgProtect($root);

        $pending = pcgComment($root, pcgUser()->profile, GatedComment::STATE_PENDING);
        $admitted = pcgComment($root, pcgUser()->profile);
        $plain = pcgPost(pcgUser()->profile, [
            'in_reply_to_id' => $root->id,
            'in_reply_to_profile_id' => $owner->profile_id,
        ]);

        Passport::actingAs($owner, ['read']);

        $ids = collect($this->getJson("/api/v1/statuses/{$root->id}/context")
            ->assertOk()
            ->json('descendants'))->pluck('id')->all();

        expect($ids)->toBe([(string) $admitted->id])
            ->and($ids)->not->toContain((string) $pending->id)
            ->and($ids)->not->toContain((string) $plain->id);
    });

    it('hands out a comment by id only once it is admitted', function () {
        $owner = pcgUser();
        $root = pcgPost($owner->profile);
        pcgProtect($root);
        $pending = pcgComment($root, pcgUser()->profile, GatedComment::STATE_PENDING);
        $admitted = pcgComment($root, pcgUser()->profile);

        Passport::actingAs(pcgUser(), ['read']);

        expect($this->getJson("/api/v1/statuses/{$pending->id}")->status())->not->toBe(200);

        $this->getJson("/api/v1/statuses/{$admitted->id}")
            ->assertOk()
            ->assertJsonPath('visibility', 'public');
    });
});

describe('serving and delivery', function () {
    beforeEach(fn () => Http::fake());

    it('serves a protected root or a gated comment only to signed requests', function () {
        $owner = pcgUser();
        $plain = pcgPost($owner->profile);
        $root = pcgPost($owner->profile);
        pcgProtect($root);
        $comment = pcgComment($root, $owner->profile);

        $this->getJson("/p/{$owner->username}/{$plain->id}.json")->assertOk();
        $this->getJson("/p/{$owner->username}/{$root->id}.json")->assertUnauthorized();
        $this->getJson("/p/{$owner->username}/{$comment->id}.json")->assertUnauthorized();
        $this->getJson("/p/{$owner->username}/{$root->id}", ['Accept' => 'application/activity+json'])->assertUnauthorized();
    });

    it('leaves protected roots out of the outbox', function () {
        $owner = pcgUser();
        $plain = pcgPost($owner->profile);
        $root = pcgPost($owner->profile);
        pcgProtect($root);

        $objects = collect(OutboxService::items($owner->profile->fresh()))
            ->map(fn (array $item) => is_array($item['object'] ?? null) ? $item['object']['id'] : ($item['object'] ?? null))
            ->all();

        expect($objects)->toContain($plain->url())
            ->and($objects)->not->toContain($root->url());
    });

    it('never delivers a protected root to followers on servers without Gated Conversations', function () {
        $owner = pcgUser();
        $bob = pcgRemote();
        pcgSeedHosts();

        Follower::create(['profile_id' => $bob->id, 'following_id' => $owner->profile_id]);

        $root = pcgPost($owner->profile);
        pcgProtect($root);

        pcgInProduction(fn () => (new StatusActivityPubDeliver($root->fresh()))->handle());

        Http::assertNothingSent();
        Queue::assertNotPushed(DeliverActivityChunk::class);
    });
});

describe('inbox discard rules', function () {
    beforeEach(fn () => Http::fake());

    it('drops replies to a gated comment or a protected root, and keeps ordinary ones', function () {
        $owner = pcgUser();
        $plain = pcgPost($owner->profile);
        $root = pcgPost($owner->profile);
        pcgProtect($root);
        $comment = pcgComment($root, pcgUser()->profile);
        $bob = pcgRemote();
        pcgSeedHosts();

        pcgDeliver($bob, pcgCreate($bob, pcgNote($bob, '1', $comment->url())));
        pcgDeliver($bob, pcgCreate($bob, pcgNote($bob, '2', $root->url())));
        pcgDeliver($bob, pcgCreate($bob, pcgNote($bob, '3', $plain->url())));

        expect(Status::whereObjectUrl($bob->remote_url.'/statuses/1')->exists())->toBeFalse()
            ->and(Status::whereObjectUrl($bob->remote_url.'/statuses/2')->exists())->toBeFalse()
            ->and(Status::whereObjectUrl($bob->remote_url.'/statuses/3')->exists())->toBeTrue();
    });

    it('refuses a gated parent for replies it fetches outside the inbox', function () {
        $owner = pcgUser();
        $plain = pcgPost($owner->profile);
        $root = pcgPost($owner->profile);
        pcgProtect($root);
        $comment = pcgComment($root, pcgUser()->profile);
        $bob = pcgRemote();
        pcgSeedHosts();

        $state = fn (string $parent, string $path) => Helpers::resolveReplyParent(pcgNote($bob, $path, $parent), $bob)['state'];

        expect($state($comment->url(), '20'))->toBe(Helpers::REPLY_PARENT_REJECTED)
            ->and($state($root->url(), '21'))->toBe(Helpers::REPLY_PARENT_REJECTED)
            ->and($state($plain->url(), '22'))->toBe(Helpers::REPLY_PARENT_RESOLVED);
    });

    it('drops a GatedNote sent in a Create or in an Update it does not hold', function () {
        $bob = pcgRemote();
        pcgSeedHosts();

        $note = pcgNote($bob, '4', null, ['type' => 'GatedNote']);

        expect(GatedInboxHandler::process(pcgCreate($bob, $note)))->toBeTrue()
            ->and(GatedInboxHandler::process(['type' => 'Update', 'actor' => $bob->remote_url, 'object' => $note]))->toBeTrue();
    });

    it('drops shares of a protected root or a gated comment', function () {
        $owner = pcgUser();
        $plain = pcgPost($owner->profile);
        $root = pcgPost($owner->profile);
        pcgProtect($root);
        $comment = pcgComment($root, pcgUser()->profile);
        $bob = pcgRemote();
        pcgSeedHosts();

        pcgDeliver($bob, pcgAnnounce($bob, $root->url(), '5'));
        pcgDeliver($bob, pcgAnnounce($bob, $comment->url(), '6'));
        pcgDeliver($bob, pcgAnnounce($bob, $plain->url(), '7'));

        expect(Status::where('profile_id', $bob->id)->whereIn('reblog_of_id', [$root->id, $comment->id])->exists())->toBeFalse()
            ->and(Status::where('profile_id', $bob->id)->where('reblog_of_id', $plain->id)->exists())->toBeTrue();
    });

    it('drops an update that would turn a gated comment into an ordinary note', function () {
        $owner = pcgUser();
        $root = pcgPost($owner->profile);
        pcgProtect($root);
        $comment = pcgComment($root, pcgUser()->profile);
        $plain = pcgPost($owner->profile);
        pcgSeedHosts();

        $update = fn (array $object) => ['type' => 'Update', 'actor' => 'https://remote.example/users/bob', 'object' => $object];

        expect(GatedInboxHandler::process($update(['id' => $comment->url(), 'type' => 'Note'])))->toBeTrue()
            ->and(GatedInboxHandler::process($update(['id' => $root->url(), 'type' => 'Note'])))->toBeTrue()
            ->and(GatedInboxHandler::process($update(['id' => $plain->url(), 'type' => 'Note'])))->toBeFalse()
            ->and(GatedInboxHandler::process($update(['id' => 'https://remote.example/users/bob', 'type' => 'Person'])))->toBeFalse();
    });

    it('ignores a quote request for a protected root', function () {
        $owner = pcgUser();
        $root = pcgPost($owner->profile);
        pcgProtect($root);
        $bob = pcgRemote();
        pcgSeedHosts();

        $quoteUrl = $bob->remote_url.'/statuses/8';

        pcgInProduction(fn () => pcgDeliver($bob, [
            '@context' => [
                'https://www.w3.org/ns/activitystreams',
                ['QuoteRequest' => 'https://w3id.org/fep/044f#QuoteRequest'],
            ],
            'id' => $quoteUrl.'/quote',
            'type' => 'QuoteRequest',
            'actor' => $bob->remote_url,
            'object' => $root->url(),
            'instrument' => $quoteUrl,
        ]));

        $sent = Queue::pushed(DeliverQuoteActivityPipeline::class)
            ->map(fn (DeliverQuoteActivityPipeline $job) => $job->activity()['type'])
            ->values()
            ->all();

        expect($sent)->toBe([]);
    });

    it('never backfills replies of a protected root', function () {
        config(['federation.activitypub.backfill.initial_wait' => 0]);

        $bob = pcgRemote();
        pcgSeedHosts();

        $root = pcgPost($bob, [
            'uri' => $bob->remote_url.'/statuses/9',
            'object_url' => $bob->remote_url.'/statuses/9',
            'local' => false,
            'created_at' => now()->subDay(),
        ]);

        expect(ReplyBackfillService::eligible($root))->toBeTrue();

        pcgProtect($root, ['container_url' => $bob->remote_url.'/statuses/9/context']);

        expect(ReplyBackfillService::eligible($root))->toBeFalse();
    });
});

describe('conversation lookups', function () {
    it('caches a lookup and forgets it when the conversation changes', function () {
        $root = pcgPost(pcgUser()->profile);

        expect(GatedConversationService::isProtected($root->id))->toBeFalse();

        $conversation = pcgProtect($root);

        expect(GatedConversationService::get($root->id))
            ->toMatchArray(['status_id' => (int) $root->id, 'policy' => 'followers', 'locked' => false]);

        $conversation->update(['locked_at' => now()]);

        expect(GatedConversationService::get($root->id)['locked'])->toBeTrue();

        $conversation->delete();

        expect(GatedConversationService::isProtected($root->id))->toBeFalse();
    });

    it('tells gated objects apart from ordinary ones', function () {
        $owner = pcgUser();
        $plain = pcgPost($owner->profile);
        $root = pcgPost($owner->profile);
        pcgProtect($root);
        $comment = pcgComment($root, $owner->profile);

        expect(GatedConversationService::isGated($plain))->toBeFalse()
            ->and(GatedConversationService::isGated($root))->toBeTrue()
            ->and(GatedConversationService::isGated($comment))->toBeTrue()
            ->and(GatedConversationService::isComment($root))->toBeFalse()
            ->and(GatedConversationService::isComment(['visibility' => 'gated']))->toBeTrue()
            ->and(GatedConversationService::isGatedUrl($comment->url()))->toBeTrue()
            ->and(GatedConversationService::isGatedUrl($plain->url()))->toBeFalse()
            ->and(GatedConversationService::isGatedType(['Object', 'GatedNote']))->toBeTrue()
            ->and(GatedConversationService::isGatedType('Note'))->toBeFalse();
    });
});

describe('circles', function () {
    it('keeps the member list fresh as people are added and removed', function () {
        $owner = pcgUser();
        $alice = pcgUser();
        $bob = pcgRemote();

        $circle = Circle::create(['profile_id' => $owner->profile_id, 'name' => 'Climbing crew']);

        expect(CircleService::memberIds($circle->id))->toBe([]);

        CircleProfile::create(['owner_id' => $owner->profile_id, 'circle_id' => $circle->id, 'profile_id' => $alice->profile_id]);
        $membership = CircleProfile::create(['owner_id' => $owner->profile_id, 'circle_id' => $circle->id, 'profile_id' => $bob->id]);

        expect(CircleService::isMember($circle->id, $alice->profile_id))->toBeTrue()
            ->and(CircleService::isMember($circle->id, $bob->id))->toBeTrue()
            ->and(CircleService::isMember($circle->id, $owner->profile_id))->toBeFalse();

        $membership->delete();

        expect(CircleService::memberIds($circle->id))->toBe([(int) $alice->profile_id]);
    });
});

describe('capability discovery', function () {
    it('lists Gated Conversations on the instance actor only while it is enabled', function () {
        Cache::forever(InstanceActor::PROFILE_KEY, json_encode([
            '@context' => ['https://www.w3.org/ns/activitystreams'],
            'id' => url('/i/actor'),
            'type' => 'Application',
        ]));

        $actor = $this->getJson('/i/actor')
            ->assertOk()
            ->assertJsonPath('implements.0.href', CapabilityService::GATED_CONVERSATIONS)
            ->json();

        expect($actor['@context'])->toContain(CapabilityService::CONTEXT);

        config(['federation.protected_comments.enabled' => false]);

        $this->getJson('/i/actor')
            ->assertOk()
            ->assertJsonMissingPath('implements');
    });

    it('links the instance actor from nodeinfo', function () {
        $links = collect($this->getJson('/.well-known/nodeinfo')->assertOk()->json('links'));

        expect($links->first()['rel'])->toBe('http://nodeinfo.diaspora.software/ns/schema/2.0')
            ->and($links->firstWhere('rel', CapabilityService::APPLICATION_REL)['href'])->toBe(url('/i/actor'));
    });

    it('reads implements lists in the shapes servers send them', function () {
        expect(CapabilityService::parse([
            ['href' => 'https://w3id.org/fep/3a95/', 'name' => 'Gated'],
            ['href' => 'https://datatracker.ietf.org/doc/html/rfc9421'],
            'https://w3id.org/fep/044f',
            ['href' => 'http://insecure.example/spec'],
            ['name' => 'no href'],
            42,
        ]))->toBe([
            'https://w3id.org/fep/3a95',
            'https://datatracker.ietf.org/doc/html/rfc9421',
            'https://w3id.org/fep/044f',
        ])
            ->and(CapabilityService::parse(['href' => 'https://w3id.org/fep/3a95']))->toBe(['https://w3id.org/fep/3a95'])
            ->and(CapabilityService::parse('https://w3id.org/fep/3a95'))->toBe([])
            ->and(CapabilityService::parse(['implements' => 'x']))->toBe([]);
    });

    it('learns what a Pixelfed peer implements when it fetches nodeinfo', function () {
        pcgSeedHosts();
        pcgFakePeer('peer.example', 'pixelfed', [
            'id' => 'https://peer.example/actor',
            'type' => 'Application',
            'implements' => [['href' => CapabilityService::GATED_CONVERSATIONS]],
        ]);

        $instance = Instance::create(['domain' => 'peer.example']);

        (new FetchNodeinfoPipeline($instance))->handle();

        expect($instance->fresh()->capabilities)->toBe(['implements' => [CapabilityService::GATED_CONVERSATIONS]])
            ->and($instance->fresh()->capabilities_checked_at)->not->toBeNull()
            ->and(CapabilityService::supportsGatedConversations('peer.example'))->toBeTrue();
    });

    it('does not count a server that is not Pixelfed or does not list the FEP', function () {
        pcgSeedHosts(['other.example', 'quiet.example']);
        pcgFakePeer('other.example', 'mastodon', [
            'id' => 'https://other.example/actor',
            'type' => 'Application',
            'implements' => [['href' => CapabilityService::GATED_CONVERSATIONS]],
        ]);

        (new FetchNodeinfoPipeline(Instance::create(['domain' => 'other.example'])))->handle();

        pcgFakePeer('quiet.example', 'pixelfed', null);

        (new FetchNodeinfoPipeline(Instance::create(['domain' => 'quiet.example'])))->handle();

        expect(CapabilityService::supportsGatedConversations('other.example'))->toBeFalse()
            ->and(CapabilityService::supportsGatedConversations('quiet.example'))->toBeFalse()
            ->and(Instance::where('domain', 'quiet.example')->first()->capabilities)->toBe(['implements' => []]);
    });

    it('keeps what it knew when the actor it was pointed at does not check out', function () {
        pcgSeedHosts();

        $instance = Instance::create([
            'domain' => 'peer.example',
            'software' => 'pixelfed',
            'capabilities' => ['implements' => [CapabilityService::GATED_CONVERSATIONS]],
        ]);

        pcgSeedFetch('https://peer.example/actor', [
            'id' => 'https://elsewhere.example/actor',
            'type' => 'Application',
            'implements' => [],
        ]);

        CapabilityService::refresh($instance, 'https://peer.example/actor');
        CapabilityService::refresh($instance, 'https://elsewhere.example/actor');

        expect($instance->fresh()->capabilities)->toBe(['implements' => [CapabilityService::GATED_CONVERSATIONS]]);
    });
});
