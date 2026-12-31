<?php

use App\Jobs\InboxPipeline\DeleteWorker;
use App\Jobs\InboxPipeline\InboxWorker;
use App\Jobs\StatusPipeline\RemoteStatusDelete;
use App\Jobs\StatusPipeline\StatusActivityPubDeliver;
use App\Models\Profile;
use App\Models\ReplyApproval;
use App\Models\Status;
use App\Models\User;
use App\Services\ActivityPubSignedFetchService;
use App\Services\Federation\ReplyBackfillCrawler;
use App\Services\RemoteVideos\RemoteVideoService;
use App\Services\Status\StatusAudienceService;
use App\Util\ActivityPub\Helpers;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

uses(LazilyRefreshDatabase::class);

const PTC_VIDEO = 'https://tube.example/videos/watch/9c9de5e8-0a1e-484a-b099-e80766180a6d';

const PTC_PUBLIC = 'https://www.w3.org/ns/activitystreams#Public';

beforeEach(function () {
    config([
        'instance.enable_cc' => false,
        'federation.activitypub.enabled' => true,
        'federation.activitypub.inbox' => true,
        'federation.activitypub.sharedInbox' => true,
        'federation.activitypub.backfill.enabled' => true,
    ]);
});

function ptcSeedHosts(): void
{
    foreach (['tube.example', 'other.example', 'evil.example', config('pixelfed.domain.app')] as $host) {
        Cache::put(
            'helpers:url:public-ips:v2:'.hash('xxh128', $host),
            ['state' => Helpers::URL_OK, 'ips' => ['93.184.216.34']],
            3600
        );
    }

    Cache::put('instances:banned:domains', [], 1209600);
}

function ptcLocal(): Profile
{
    $user = User::factory()->create();
    $user->refresh();

    return $user->profile;
}

function ptcRemote(string $actor, string $keyFragment = '#main-key'): array
{
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    $domain = parse_url($actor, PHP_URL_HOST);

    $profile = Profile::factory()->remote()->create([
        'domain' => $domain,
        'username' => '@'.basename($actor)."@{$domain}",
        'remote_url' => $actor,
        'inbox_url' => $actor.'/inbox',
        'sharedInbox' => "https://{$domain}/inbox",
        'key_id' => $actor.'#main-key',
        'public_key' => openssl_pkey_get_details($key)['key'],
        'last_fetched_at' => now(),
    ]);

    return ['key' => $key, 'key_id' => $actor.$keyFragment, 'actor' => $actor, 'profile' => $profile];
}

function ptcVideoObject(array $overrides = []): array
{
    return array_merge([
        '@context' => ['https://www.w3.org/ns/activitystreams', 'https://w3id.org/security/v1', ['pt' => 'https://joinpeertube.org/ns#', 'Hashtag' => 'as:Hashtag']],
        'type' => 'Video',
        'id' => PTC_VIDEO,
        'name' => 'A video',
        'duration' => 'PT60S',
        'uuid' => '9c9de5e8-0a1e-484a-b099-e80766180a6d',
        'commentsPolicy' => 1,
        'canReply' => null,
        'published' => now()->subDay()->toJSON(),
        'updated' => now()->subDay()->toJSON(),
        'mediaType' => 'text/markdown',
        'content' => 'about',
        'url' => [['type' => 'Link', 'mediaType' => 'text/html', 'href' => 'https://tube.example/w/abc']],
        'comments' => PTC_VIDEO.'/comments',
        'to' => [PTC_PUBLIC],
        'cc' => ['https://tube.example/accounts/owner/followers'],
        'attributedTo' => [
            ['type' => 'Person', 'id' => 'https://tube.example/accounts/owner'],
            ['type' => 'Group', 'id' => 'https://tube.example/video-channels/channel'],
        ],
    ], $overrides);
}

function ptcVideo(array $overrides = []): Status
{
    $status = RemoteVideoService::store(ptcVideoObject($overrides));
    $status->forceFill(['created_at' => now()->subDay()])->save();

    return $status;
}

function ptcComment(int $id, string $actor, string $inReplyTo = PTC_VIDEO, array $overrides = [], string $prefix = PTC_VIDEO.'/comments/'): array
{
    return array_merge([
        '@context' => ['https://www.w3.org/ns/activitystreams', 'https://w3id.org/security/v1', ['pt' => 'https://joinpeertube.org/ns#', 'ApproveReply' => 'pt:ApproveReply', 'replyApproval' => ['@id' => 'pt:replyApproval', '@type' => '@id']]],
        'to' => [PTC_PUBLIC],
        'cc' => [$actor.'/followers', 'https://tube.example/accounts/owner', 'https://tube.example/video-channels/channel'],
        'type' => 'Note',
        'id' => $prefix.$id,
        'content' => "comment **{$id}**",
        'mediaType' => 'text/markdown',
        'inReplyTo' => $inReplyTo,
        'audience' => 'https://tube.example/video-channels/channel',
        'updated' => now()->toJSON(),
        'published' => now()->toJSON(),
        'url' => $prefix.$id,
        'attributedTo' => $actor,
        'replyApproval' => $prefix.$id.'/approve-reply',
        'tag' => [],
    ], $overrides);
}

function ptcCreate(array $comment): array
{
    return [
        '@context' => $comment['@context'],
        'to' => $comment['to'],
        'cc' => $comment['cc'],
        'type' => 'Create',
        'id' => $comment['id'].'/activity',
        'actor' => $comment['attributedTo'],
        'object' => array_diff_key($comment, ['@context' => 1]),
        'signature' => ['type' => 'RsaSignature2017', 'creator' => $comment['attributedTo'], 'created' => now()->toJSON(), 'signatureValue' => 'abc'],
    ];
}

function ptcHeaders(array $signer, string $body, string $method = 'post', string $path = '/f/inbox'): array
{
    $values = ['host' => config('pixelfed.domain.app'), 'date' => now()->toRfc7231String(), 'digest' => 'SHA-256='.base64_encode(hash('sha256', $body, true))];
    $covered = $method === 'post' ? ['(request-target)', 'host', 'date', 'digest'] : ['(request-target)', 'host', 'date'];
    $lines = array_map(fn (string $name) => $name === '(request-target)' ? "(request-target): {$method} {$path}" : "{$name}: {$values[$name]}", $covered);
    openssl_sign(implode("\n", $lines), $signature, $signer['key'], OPENSSL_ALGO_SHA256);

    return array_map(fn ($value) => [$value], $values) + [
        'signature' => ['keyId="'.$signer['key_id'].'",algorithm="rsa-sha256",headers="'.implode(' ', $covered).'",signature="'.base64_encode($signature).'"'],
    ];
}

function ptcDeliver(array $signer, array $activity): void
{
    $body = json_encode($activity, JSON_UNESCAPED_SLASHES);

    (new InboxWorker(ptcHeaders($signer, $body), $body))->handle();
}

function ptcServe(array $documents): void
{
    Http::fake(array_map(
        fn (array $document) => Http::response(json_encode($document, JSON_UNESCAPED_SLASHES), 200, ['Content-Type' => 'application/activity+json']),
        $documents
    ) + ['*' => Http::response('', 404)]);
}

function ptcReply(Profile $author, Status $parent, array $overrides = []): Status
{
    return Status::factory()->create(array_merge([
        'profile_id' => $author->id,
        'in_reply_to_id' => $parent->id,
        'in_reply_to_profile_id' => $parent->profile_id,
        'scope' => 'public',
        'visibility' => 'public',
        'type' => 'text',
        'local' => true,
        'uri' => null,
        'url' => null,
        'object_url' => null,
        'caption' => 'hello from pixelfed',
    ], $overrides));
}

describe('comments from peertube', function () {
    it('stores a comment sent by its author', function (string $fragment) {
        ptcRemote('https://tube.example/accounts/owner');
        ptcRemote('https://tube.example/video-channels/channel');
        $bob = ptcRemote('https://tube.example/accounts/bob', $fragment);
        ptcSeedHosts();
        ptcServe([]);
        $video = ptcVideo();

        ptcDeliver($bob, ptcCreate(ptcComment(1, $bob['actor'])));

        $comment = Status::whereObjectUrl(PTC_VIDEO.'/comments/1')->first();
        expect($comment)->not->toBeNull()
            ->and((int) $comment->in_reply_to_id)->toBe((int) $video->id)
            ->and((int) $comment->profile_id)->toBe((int) $bob['profile']->id);
    })->with(['current' => ['#main-key'], 'before 7' => ['']]);

    it('renders markdown', function () {
        ptcRemote('https://tube.example/accounts/owner');
        $bob = ptcRemote('https://tube.example/accounts/bob');
        ptcSeedHosts();
        ptcServe([]);
        ptcVideo();

        ptcDeliver($bob, ptcCreate(ptcComment(1, $bob['actor'], overrides: ['content' => "one **two**\nthree\n\n<script>alert(1)</script>\n\nhttps://example.com"])));

        $comment = Status::whereObjectUrl(PTC_VIDEO.'/comments/1')->first();
        expect($comment->rendered)->toContain('one two')
            ->toContain('<br>')
            ->toContain('href="https://example.com"')
            ->not->toContain('**')
            ->not->toContain('script')
            ->and($comment->caption)->not->toContain('**');
    });

    it('stores a comment the video server forwarded for someone else', function () {
        ptcRemote('https://tube.example/accounts/owner');
        $server = ptcRemote('https://tube.example/accounts/peertube');
        $carol = ptcRemote('https://other.example/users/carol');
        ptcSeedHosts();
        $comment = ptcComment(7, $carol['actor'], prefix: 'https://other.example/notes/');
        ptcServe([$comment['id'] => $comment]);
        $video = ptcVideo();

        ptcDeliver($server, ptcCreate($comment));

        $stored = Status::whereObjectUrl($comment['id'])->first();
        expect($stored)->not->toBeNull()
            ->and((int) $stored->in_reply_to_id)->toBe((int) $video->id)
            ->and((int) $stored->profile_id)->toBe((int) $carol['profile']->id);
    });

    it('takes a forwarded comment from its own server, not from the forwarder', function () {
        ptcRemote('https://tube.example/accounts/owner');
        $server = ptcRemote('https://tube.example/accounts/peertube');
        $carol = ptcRemote('https://other.example/users/carol');
        ptcSeedHosts();
        $comment = ptcComment(7, $carol['actor'], prefix: 'https://other.example/notes/');
        ptcServe([$comment['id'] => $comment]);
        ptcVideo();

        ptcDeliver($server, ptcCreate(array_merge($comment, ['content' => 'forged'])));

        expect(Status::whereObjectUrl($comment['id'])->value('caption'))->toContain('comment 7');
    });

    it('ignores forwarded activities that are not about a known video', function (array $overrides, bool $signed) {
        ptcRemote('https://tube.example/accounts/owner');
        $server = ptcRemote($signed ? 'https://tube.example/accounts/peertube' : 'https://evil.example/users/mallory');
        $carol = ptcRemote('https://other.example/users/carol');
        ptcSeedHosts();
        $comment = ptcComment(7, $carol['actor'], prefix: 'https://other.example/notes/', overrides: $overrides);
        ptcServe([$comment['id'] => $comment]);
        ptcVideo();

        ptcDeliver($server, ptcCreate($comment));

        expect(Status::whereObjectUrl($comment['id'])->exists())->toBeFalse();
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'other.example'));
    })->with([
        'unknown thread' => [['inReplyTo' => 'https://tube.example/videos/watch/unknown'], true],
        'forwarder is not the video server' => [[], false],
    ]);

    it('backfills the comments a video already has', function () {
        ptcRemote('https://tube.example/accounts/owner');
        $bob = ptcRemote('https://tube.example/accounts/bob');
        $carol = ptcRemote('https://other.example/users/carol');
        ptcSeedHosts();
        $first = ptcComment(1, $bob['actor']);
        $nested = ptcComment(2, $carol['actor'], $first['id'], prefix: 'https://other.example/notes/');
        $deep = ptcComment(3, $bob['actor'], $nested['id']);
        ptcServe([
            PTC_VIDEO.'/comments?page=1' => ['@context' => 'https://www.w3.org/ns/activitystreams', 'id' => PTC_VIDEO.'/comments?page=1', 'type' => 'OrderedCollectionPage', 'next' => PTC_VIDEO.'/comments?page=2', 'partOf' => PTC_VIDEO.'/comments', 'orderedItems' => [$first['id'], $nested['id']], 'totalItems' => 3],
            PTC_VIDEO.'/comments?page=2' => ['@context' => 'https://www.w3.org/ns/activitystreams', 'id' => PTC_VIDEO.'/comments?page=2', 'type' => 'OrderedCollectionPage', 'partOf' => PTC_VIDEO.'/comments', 'orderedItems' => [$deep['id']], 'totalItems' => 3],
            PTC_VIDEO.'/comments' => ['@context' => 'https://www.w3.org/ns/activitystreams', 'id' => PTC_VIDEO.'/comments', 'type' => 'OrderedCollection', 'totalItems' => 3, 'first' => PTC_VIDEO.'/comments?page=1'],
            PTC_VIDEO => ptcVideoObject(),
            $first['id'] => $first,
            $nested['id'] => $nested,
            $deep['id'] => $deep,
        ]);
        $video = ptcVideo();

        $found = (new ReplyBackfillCrawler($video))->run();

        $ids = Status::whereIn('object_url', [$first['id'], $nested['id'], $deep['id']])->pluck('in_reply_to_id', 'object_url');
        expect($found)->toBe(3)
            ->and((int) $ids[$first['id']])->toBe((int) $video->id)
            ->and((int) $ids[$nested['id']])->toBe((int) Status::whereObjectUrl($first['id'])->value('id'))
            ->and((int) $ids[$deep['id']])->toBe((int) Status::whereObjectUrl($nested['id'])->value('id'));
    });

    it('lets the video owner remove a comment', function (string $who, bool $removed) {
        $owner = ptcRemote('https://tube.example/accounts/owner');
        $bob = ptcRemote('https://tube.example/accounts/bob');
        $carol = ptcRemote('https://other.example/users/carol');
        ptcSeedHosts();
        ptcServe([]);
        $video = ptcVideo();
        $comment = Helpers::storeStatus('https://other.example/notes/7', $carol['profile'], ptcComment(7, $carol['actor'], prefix: 'https://other.example/notes/'));
        expect((int) $comment->in_reply_to_id)->toBe((int) $video->id);
        Bus::fake([RemoteStatusDelete::class]);

        $signer = $who === 'owner' ? $owner : $bob;
        $body = json_encode([
            '@context' => 'https://www.w3.org/ns/activitystreams',
            'type' => 'Delete',
            'id' => 'https://other.example/notes/7/delete',
            'actor' => $signer['actor'],
            'object' => 'https://other.example/notes/7',
            'to' => [PTC_PUBLIC],
            'cc' => [],
        ], JSON_UNESCAPED_SLASHES);
        $headers = ptcHeaders($signer, $body);

        $this->call('POST', '/f/inbox', [], [], [], [
            'CONTENT_TYPE' => 'application/activity+json',
            'HTTP_DATE' => $headers['date'][0],
            'HTTP_DIGEST' => $headers['digest'][0],
            'HTTP_SIGNATURE' => $headers['signature'][0],
        ], $body)->assertOk();

        $removed ? Bus::assertDispatched(RemoteStatusDelete::class) : Bus::assertNotDispatched(RemoteStatusDelete::class);
    })->with(['owner' => ['owner', true], 'someone else' => ['bob', false]]);
});

describe('forwarded deletes', function () {
    it('removes a comment only when its own server says it is gone', function (mixed $answer, bool $removed) {
        ptcRemote('https://tube.example/accounts/owner');
        $server = ptcRemote('https://tube.example/accounts/peertube');
        $carol = ptcRemote('https://other.example/users/carol');
        ptcSeedHosts();
        $comment = ptcComment(7, $carol['actor'], prefix: 'https://other.example/notes/');
        Http::fake([
            $comment['id'] => is_int($answer) ? Http::response('', $answer) : Http::response(json_encode(array_merge($comment, $answer)), 200, ['Content-Type' => 'application/activity+json']),
            '*' => Http::response('', 404),
        ]);
        ptcVideo();
        Helpers::storeStatus($comment['id'], $carol['profile'], $comment);
        Bus::fake([RemoteStatusDelete::class]);

        $body = json_encode([
            '@context' => 'https://www.w3.org/ns/activitystreams',
            'type' => 'Delete',
            'id' => $comment['id'].'#delete',
            'actor' => $carol['actor'],
            'object' => ['type' => 'Tombstone', 'id' => $comment['id']],
            'to' => [PTC_PUBLIC],
        ], JSON_UNESCAPED_SLASHES);

        (new DeleteWorker(ptcHeaders($server, $body), $body))->handle();

        $removed ? Bus::assertDispatched(RemoteStatusDelete::class) : Bus::assertNotDispatched(RemoteStatusDelete::class);
    })->with([
        'gone' => [410, true],
        'missing' => [404, true],
        'tombstone' => [['type' => 'Tombstone'], true],
        'still there' => [[], false],
        'server is down' => [500, false],
    ]);

    it('lets the video owner remove a comment from the same server', function () {
        $owner = ptcRemote('https://tube.example/accounts/owner');
        $bob = ptcRemote('https://tube.example/accounts/bob');
        ptcSeedHosts();
        ptcServe([]);
        ptcVideo();
        $comment = Helpers::storeStatus(PTC_VIDEO.'/comments/1', $bob['profile'], ptcComment(1, $bob['actor']));
        Bus::fake([RemoteStatusDelete::class]);

        $body = json_encode(['@context' => 'https://www.w3.org/ns/activitystreams', 'type' => 'Delete', 'id' => $comment->object_url.'/delete', 'actor' => $owner['actor'], 'object' => $comment->object_url], JSON_UNESCAPED_SLASHES);
        (new DeleteWorker(ptcHeaders($owner, $body), $body))->handle();

        Bus::assertDispatched(RemoteStatusDelete::class);
    });

    it('never removes a local comment', function () {
        $owner = ptcRemote('https://tube.example/accounts/owner');
        ptcSeedHosts();
        ptcServe([]);
        $comment = ptcReply(ptcLocal(), ptcVideo());

        $body = json_encode(['@context' => 'https://www.w3.org/ns/activitystreams', 'type' => 'Delete', 'id' => $comment->url().'/delete', 'actor' => $owner['actor'], 'object' => $comment->url()], JSON_UNESCAPED_SLASHES);
        (new DeleteWorker(ptcHeaders($owner, $body), $body))->handle();

        expect(Status::whereKey($comment->id)->exists())->toBeTrue();
    });
});

describe('comments to peertube', function () {
    it('delivers a comment on a video to its server', function () {
        ptcRemote('https://tube.example/accounts/owner');
        ptcSeedHosts();
        ptcServe([]);
        $comment = ptcReply(ptcLocal(), ptcVideo());

        expect(StatusAudienceService::inboxes($comment))->toContain('https://tube.example/inbox')
            ->and($comment->inReplyToUri())->toBe(PTC_VIDEO);
    });

    it('delivers a reply further down the thread to the server of the video', function (string $parent) {
        ptcRemote('https://tube.example/accounts/owner');
        $carol = ptcRemote('https://other.example/users/carol');
        ptcSeedHosts();
        ptcServe([]);
        $video = ptcVideo();
        $above = $parent === 'local'
            ? ptcReply(ptcLocal(), $video)
            : Helpers::storeStatus('https://other.example/notes/7', $carol['profile'], ptcComment(7, $carol['actor'], prefix: 'https://other.example/notes/'));
        $comment = ptcReply(ptcLocal(), $above);

        expect(StatusAudienceService::inboxes($comment))->toContain('https://tube.example/inbox');
    })->with(['local', 'another server']);

    it('posts a signed comment to the shared inbox', function () {
        ptcRemote('https://tube.example/accounts/owner');
        ptcSeedHosts();
        Http::fake(['https://tube.example/inbox' => Http::response('', 204), '*' => Http::response('', 404)]);
        $author = ptcLocal();
        $comment = ptcReply($author, ptcReply(ptcLocal(), ptcVideo()));

        $environment = app()['env'];
        app()['env'] = 'production';

        try {
            StatusActivityPubDeliver::dispatchSync($comment);
        } finally {
            app()['env'] = $environment;
        }

        Http::assertSent(function ($request) use ($author, $comment) {
            $activity = json_decode($request->body(), true);

            return $request->url() === 'https://tube.example/inbox'
                && $request->hasHeader('Signature')
                && $activity['type'] === 'Create'
                && $activity['actor'] === $author->permalink()
                && $activity['object']['id'] === $comment->url();
        });
    });

    it('keeps a followers-only reply away from the server of the video', function () {
        ptcRemote('https://tube.example/accounts/owner');
        ptcSeedHosts();
        ptcServe([]);
        $above = ptcReply(ptcLocal(), ptcVideo());
        $comment = ptcReply(ptcLocal(), $above, ['scope' => 'private', 'visibility' => 'private']);

        expect(StatusAudienceService::inboxes($comment))->not->toContain('https://tube.example/inbox');
    });

    it('answers the signed fetch peertube makes for the comment', function (string $fragment) {
        $server = ptcRemote('https://tube.example/accounts/peertube', $fragment);
        ptcSeedHosts();
        $headers = ptcHeaders($server, '', 'get', '/p/bob/1');
        $request = Request::create('https://'.config('pixelfed.domain.app').'/p/bob/1');
        $request->headers->set('Host', config('pixelfed.domain.app'));
        $request->headers->set('Date', $headers['date'][0]);
        $request->headers->set('Signature', $headers['signature'][0]);

        expect(ActivityPubSignedFetchService::verify($request)?->id)->toBe($server['profile']->id);
    })->with(['current' => ['#main-key'], 'before 7' => ['']]);

    it('serves the comment to peertube', function () {
        ptcRemote('https://tube.example/accounts/owner');
        ptcSeedHosts();
        ptcServe([]);
        $author = ptcLocal();
        $comment = ptcReply($author, ptcVideo());

        $this->get("/p/{$author->username}/{$comment->id}", ['Accept' => 'application/activity+json, application/ld+json'])
            ->assertOk()
            ->assertHeader('Content-Type', 'application/activity+json')
            ->assertJsonPath('id', $comment->url())
            ->assertJsonPath('type', 'Note')
            ->assertJsonPath('inReplyTo', PTC_VIDEO)
            ->assertJsonPath('to.0', PTC_PUBLIC);
    });

    it('marks a comment approved and sends it again', function () {
        $owner = ptcRemote('https://tube.example/accounts/owner');
        ptcSeedHosts();
        ptcServe([]);
        $comment = ptcReply(ptcLocal(), ptcVideo(['commentsPolicy' => 3]));

        expect(ReplyApproval::whereStatusId($comment->id)->value('state'))->toBe(ReplyApproval::STATE_PENDING);

        ptcDeliver($owner, [
            '@context' => 'https://www.w3.org/ns/activitystreams',
            'type' => 'ApproveReply',
            'id' => PTC_VIDEO.'/comments/5/approve-reply',
            'actor' => $owner['actor'],
            'inReplyTo' => PTC_VIDEO,
            'object' => $comment->url(),
        ]);

        expect(ReplyApproval::whereStatusId($comment->id)->value('state'))->toBe(ReplyApproval::STATE_APPROVED);
    });
});
