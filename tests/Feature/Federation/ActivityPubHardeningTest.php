<?php

use App\Jobs\InboxPipeline\ActivityHandler;
use App\Jobs\InboxPipeline\DeleteWorker;
use App\Jobs\InboxPipeline\InboxValidator;
use App\Jobs\InboxPipeline\InboxWorker;
use App\Jobs\StoryPipeline\StoryFetch;
use App\Models\Follower;
use App\Models\Profile;
use App\Models\Status;
use App\Models\Story;
use App\Models\User;
use App\Services\ActivityPubFetchService;
use App\Services\ActivityPubSignedFetchService;
use App\Util\ActivityPub\Helpers;
use App\Util\ActivityPub\Inbox;
use App\Util\ActivityPub\Validator\MoveValidator;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Queue::fake();

    config([
        'instance.enable_cc' => false,
        'federation.activitypub.enabled' => true,
        'federation.activitypub.inbox' => true,
        'federation.activitypub.sharedInbox' => true,
    ]);
});

function aphSeedHosts(): void
{
    foreach (['evil.example', 'victim.example', 'www.victim.example', config('pixelfed.domain.app')] as $host) {
        Cache::put(
            'helpers:url:public-ips:v2:'.hash('xxh128', $host),
            ['state' => Helpers::URL_OK, 'ips' => ['93.184.216.34']],
            3600
        );
    }

    Cache::put('instances:banned:domains', [], 1209600);
}

function aphLocal(): Profile
{
    $user = User::factory()->create();
    $user->refresh();

    return $user->profile;
}

function aphRemote(string $domain, string $username): array
{
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    $actor = "https://{$domain}/users/{$username}";

    $profile = Profile::factory()->remote()->create([
        'domain' => $domain,
        'username' => "@{$username}@{$domain}",
        'remote_url' => $actor,
        'inbox_url' => $actor.'/inbox',
        'sharedInbox' => "https://{$domain}/inbox",
        'key_id' => $actor.'#main-key',
        'public_key' => openssl_pkey_get_details($key)['key'],
        'last_fetched_at' => now(),
    ]);

    return ['key' => $key, 'key_id' => $actor.'#main-key', 'actor' => $actor, 'profile' => $profile];
}

function aphSign(array $signer, string $path, string $body, array $covered = ['(request-target)', 'host', 'date', 'digest'], array $overrides = [], string $method = 'post'): array
{
    $values = array_merge([
        'host' => config('pixelfed.domain.app'),
        'date' => now()->toRfc7231String(),
        'digest' => 'SHA-256='.base64_encode(hash('sha256', $body, true)),
    ], $overrides);

    $lines = array_map(
        fn (string $name) => $name === '(request-target)' ? "(request-target): {$method} {$path}" : "{$name}: {$values[$name]}",
        $covered
    );

    openssl_sign(implode("\n", $lines), $signature, $signer['key'], OPENSSL_ALGO_SHA256);

    return [
        'host' => [$values['host']],
        'date' => [$values['date']],
        'digest' => [$values['digest']],
        'content-type' => ['application/activity+json'],
        'signature' => ['keyId="'.$signer['key_id'].'",algorithm="rsa-sha256",headers="'.implode(' ', $covered).'",signature="'.base64_encode($signature).'"'],
    ];
}

function aphFollow(string $actor, string $object): string
{
    return json_encode([
        '@context' => 'https://www.w3.org/ns/activitystreams',
        'id' => $actor.'/follows/'.uniqid(),
        'type' => 'Follow',
        'actor' => $actor,
        'object' => $object,
    ], JSON_UNESCAPED_SLASHES);
}

function aphNote(array $overrides = []): array
{
    return array_merge([
        '@context' => 'https://www.w3.org/ns/activitystreams',
        'id' => 'https://evil.example/notes/1',
        'type' => 'Note',
        'attributedTo' => 'https://evil.example/users/mallory',
        'published' => now()->toAtomString(),
        'to' => ['https://www.w3.org/ns/activitystreams#Public'],
        'cc' => [],
        'content' => 'forged',
    ], $overrides);
}

function aphServe(array $documents): void
{
    Http::fake(array_map(
        fn (mixed $document) => is_array($document)
            ? Http::response(json_encode($document, JSON_UNESCAPED_SLASHES), 200, ['Content-Type' => 'application/activity+json'])
            : $document,
        $documents
    ) + ['*' => Http::response('', 404)]);
}

function aphPng(int $width, int $height): string
{
    $chunk = fn (string $type, string $data) => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));

    return "\x89PNG\r\n\x1a\n"
        .$chunk('IHDR', pack('NNCCCCC', $width, $height, 8, 0, 0, 0, 0))
        .$chunk('IDAT', gzcompress(str_repeat("\0".str_repeat("\0", $width), $height)))
        .$chunk('IEND', '');
}

function aphStory(string $attributedTo, array $overrides = []): StoryFetch
{
    Http::fake([
        'https://evil.example/stories/1/bearcap*' => Http::response(array_merge([
            '@context' => 'https://www.w3.org/ns/activitystreams',
            'id' => 'https://evil.example/stories/1',
            'type' => 'Story',
            'to' => ['https://evil.example/users/mallory/followers'],
            'attributedTo' => $attributedTo,
            'published' => now()->toAtomString(),
            'expiresAt' => now()->addDay()->toAtomString(),
            'duration' => 5,
            'can_react' => true,
            'can_reply' => true,
            'attachment' => ['type' => 'Image', 'url' => 'https://evil.example/story.png', 'mediaType' => 'image/png'],
        ], $overrides), 200, ['Content-Type' => 'application/json']),
        'https://evil.example/story.png' => Http::response(aphPng(1080, 1920), 200, ['Content-Type' => 'image/png']),
        '*' => Http::response('', 404),
    ]);

    return new StoryFetch([
        'id' => 'https://evil.example/stories/1/activity',
        'type' => 'Add',
        'actor' => 'https://evil.example/users/mallory',
        'object' => ['type' => 'Story', 'object' => 'bear:?t=0123456789abcdef&u=https://evil.example/stories/1/bearcap'],
    ]);
}

describe('draft-cavage signature strength', function () {
    it('accepts a fully signed delivery', function () {
        $local = aphLocal();
        $alice = aphRemote('victim.example', 'alice');
        aphSeedHosts();
        $body = aphFollow($alice['actor'], $local->permalink());

        (new InboxWorker(aphSign($alice, '/f/inbox', $body), $body))->handle();

        Queue::assertPushed(ActivityHandler::class, 1);
    });

    it('drops a delivery that leaves out a required header', function (array $covered) {
        $local = aphLocal();
        $alice = aphRemote('victim.example', 'alice');
        aphSeedHosts();
        $body = aphFollow($alice['actor'], $local->permalink());

        (new InboxWorker(aphSign($alice, '/f/inbox', $body, $covered), $body))->handle();
        (new InboxValidator($local->username, aphSign($alice, "/users/{$local->username}/inbox", $body, $covered), $body))->handle();

        Queue::assertNotPushed(ActivityHandler::class);
    })->with([
        'digest' => [['(request-target)', 'host', 'date']],
        'date' => [['(request-target)', 'host', 'digest']],
        'host' => [['(request-target)', 'date', 'digest']],
        'request target' => [['host', 'date', 'digest']],
    ]);

    it('drops a swapped body when the digest was not signed', function () {
        $local = aphLocal();
        $alice = aphRemote('victim.example', 'alice');
        aphSeedHosts();
        $headers = aphSign($alice, '/f/inbox', aphFollow($alice['actor'], $local->permalink()), ['(request-target)', 'host', 'date']);
        $forged = json_encode(['id' => $alice['actor'].'#delete', 'type' => 'Undo', 'actor' => $alice['actor'], 'object' => ['type' => 'Follow', 'object' => $local->permalink()]]);

        (new InboxWorker($headers, $forged))->handle();

        Queue::assertNotPushed(ActivityHandler::class);
    });

    it('drops a delivery that was signed for another server', function () {
        $local = aphLocal();
        $alice = aphRemote('victim.example', 'alice');
        aphSeedHosts();
        $body = aphFollow($alice['actor'], $local->permalink());

        (new InboxWorker(aphSign($alice, '/f/inbox', $body, overrides: ['host' => 'evil.example']), $body))->handle();

        Queue::assertNotPushed(ActivityHandler::class);
    });

    it('answers a weak signature with a 401', function (string $path) {
        $local = aphLocal();
        $alice = aphRemote('victim.example', 'alice');
        aphSeedHosts();
        $path = str_replace('{username}', $local->username, $path);
        $body = aphFollow($alice['actor'], $local->permalink());
        $headers = aphSign($alice, $path, $body, ['(request-target)', 'host', 'date']);

        $this->call('POST', $path, [], [], [], [
            'CONTENT_TYPE' => 'application/activity+json',
            'HTTP_DATE' => $headers['date'][0],
            'HTTP_DIGEST' => $headers['digest'][0],
            'HTTP_SIGNATURE' => $headers['signature'][0],
        ], $body)->assertUnauthorized();

        Queue::assertNotPushed(InboxWorker::class);
        Queue::assertNotPushed(InboxValidator::class);
        Queue::assertNotPushed(DeleteWorker::class);
    })->with(['/f/inbox', '/users/{username}/inbox']);

    it('does not accept a signed fetch replayed from another server', function (string $host, bool $accepted) {
        $alice = aphRemote('victim.example', 'alice');
        aphSeedHosts();
        $headers = aphSign($alice, '/users/bob', '', ['(request-target)', 'host', 'date'], ['host' => $host], 'get');
        $request = Request::create('https://'.config('pixelfed.domain.app').'/users/bob');
        $request->headers->set('Host', $host);
        $request->headers->set('Date', $headers['date'][0]);
        $request->headers->set('Signature', $headers['signature'][0]);

        expect(ActivityPubSignedFetchService::verify($request)?->id)->toBe($accepted ? $alice['profile']->id : null);
    })->with([
        'this server' => [fn () => config('pixelfed.domain.app'), true],
        'this server with a port' => [fn () => config('pixelfed.domain.app').':443', true],
        'another server' => ['evil.example', false],
    ]);
});

describe('inbox', function () {
    it('ignores a replay for as long as the signature is valid', function () {
        $local = aphLocal();
        $alice = aphRemote('victim.example', 'alice');
        aphSeedHosts();
        $body = aphFollow($alice['actor'], $local->permalink());
        $headers = aphSign($alice, '/f/inbox', $body);

        (new InboxWorker($headers, $body))->handle();

        foreach ([2, 10, 11] as $hours) {
            $this->travel($hours)->hours();
            aphSeedHosts();
            (new InboxWorker($headers, $body))->handle();
        }

        Queue::assertPushed(ActivityHandler::class, 1);
    });

    it('drops an activity from a local actor that came back from another server', function () {
        $local = aphLocal();
        $target = aphLocal();
        aphSeedHosts();
        $signer = [
            'key' => openssl_pkey_get_private($local->private_key),
            'key_id' => $local->keyId(),
        ];
        $local->forceFill(['key_id' => $local->keyId(), 'remote_url' => $local->permalink()])->save();
        $body = aphFollow($local->permalink(), $target->permalink());

        (new InboxWorker(aphSign($signer, '/f/inbox', $body), $body))->handle();

        Queue::assertNotPushed(ActivityHandler::class);
    });

    it('ignores malformed activities without failing', function (string $path, mixed $activity) {
        $local = aphLocal();
        $alice = aphRemote('victim.example', 'alice');
        aphSeedHosts();
        $path = str_replace('{username}', $local->username, $path);
        $body = json_encode($activity);
        $headers = aphSign($alice, $path, $body);

        $this->call('POST', $path, [], [], [], [
            'CONTENT_TYPE' => 'application/activity+json',
            'HTTP_DATE' => $headers['date'][0],
            'HTTP_DIGEST' => $headers['digest'][0],
            'HTTP_SIGNATURE' => $headers['signature'][0],
        ], $body)->assertOk();

        Queue::assertNotPushed(InboxWorker::class);
        Queue::assertNotPushed(InboxValidator::class);
        Queue::assertNotPushed(DeleteWorker::class);
    })->with(['/f/inbox', '/users/{username}/inbox'])->with([
        'id is a list' => [['id' => ['https://victim.example/1'], 'type' => 'Follow', 'actor' => 'https://victim.example/users/alice']],
        'id is an object' => [['id' => ['id' => 'x'], 'type' => 'Delete', 'object' => 'x']],
        'body is a string' => ['nope'],
        'type is missing' => [['id' => 'https://victim.example/1', 'actor' => 'https://victim.example/users/alice']],
        'type is a list' => [['id' => 'https://victim.example/1', 'type' => ['Follow'], 'actor' => 'https://victim.example/users/alice']],
    ]);

    it('refuses a payload over the size limit', function (string $path) {
        config(['federation.activitypub.max_payload_size' => 1024]);
        $local = aphLocal();
        $alice = aphRemote('victim.example', 'alice');
        aphSeedHosts();
        $path = str_replace('{username}', $local->username, $path);
        $body = json_encode(['id' => 'https://victim.example/1', 'type' => 'Create', 'actor' => $alice['actor'], 'object' => str_repeat('a', 2048)]);
        $headers = aphSign($alice, $path, $body);

        $this->call('POST', $path, [], [], [], [
            'CONTENT_TYPE' => 'application/activity+json',
            'HTTP_DATE' => $headers['date'][0],
            'HTTP_DIGEST' => $headers['digest'][0],
            'HTTP_SIGNATURE' => $headers['signature'][0],
        ], $body)->assertStatus(413);

        Queue::assertNotPushed(InboxWorker::class);
        Queue::assertNotPushed(InboxValidator::class);
        Queue::assertNotPushed(DeleteWorker::class);
    })->with(['/f/inbox', '/users/{username}/inbox']);

    it('only lets an account move itself', function () {
        $move = [
            '@context' => 'https://www.w3.org/ns/activitystreams',
            'type' => 'Move',
            'actor' => 'https://victim.example/users/alice',
            'object' => 'https://victim.example/users/alice',
            'target' => 'https://evil.example/users/alice',
        ];

        expect(MoveValidator::validate($move))->toBeTrue()
            ->and(MoveValidator::validate(['actor' => 'https://evil.example/users/mallory'] + $move))->toBeFalse();
    });
});

describe('fetched posts', function () {
    it('does not store a post under an author from another server', function () {
        $alice = aphRemote('victim.example', 'alice');
        aphRemote('evil.example', 'mallory');
        aphSeedHosts();
        aphServe(['https://evil.example/notes/1' => aphNote([
            'attributedTo' => ['https://evil.example/users/mallory', ['type' => 'Person', 'id' => $alice['actor']]],
        ])]);

        expect(Helpers::statusFirstOrFetch('https://evil.example/notes/1'))->toBeNull()
            ->and(Status::whereProfileId($alice['profile']->id)->exists())->toBeFalse();
    });

    it('does not store a post under a local author', function () {
        $local = aphLocal();
        aphRemote('evil.example', 'mallory');
        aphSeedHosts();
        aphServe(['https://evil.example/notes/1' => aphNote([
            'attributedTo' => ['https://evil.example/users/mallory', ['type' => 'Person', 'id' => $local->permalink()]],
        ])]);

        expect(Helpers::statusFirstOrFetch('https://evil.example/notes/1'))->toBeNull()
            ->and(Status::whereProfileId($local->id)->exists())->toBeFalse();
    });

    it('does not let a post take over one from another server', function (array $overrides, bool $stored) {
        $alice = aphRemote('victim.example', 'alice');
        aphRemote('evil.example', 'mallory');
        aphSeedHosts();
        $original = Status::factory()->create([
            'profile_id' => $alice['profile']->id,
            'uri' => 'https://victim.example/notes/9',
            'url' => 'https://victim.example/notes/9',
            'object_url' => 'https://victim.example/notes/9',
            'caption' => 'original',
            'local' => false,
        ]);
        aphServe(['https://evil.example/notes/1' => aphNote($overrides)]);

        $status = Helpers::statusFirstOrFetch('https://evil.example/notes/1');

        expect($status?->uri)->toBe($stored ? 'https://evil.example/notes/1' : null);

        $original->refresh();
        expect((int) $original->profile_id)->toBe((int) $alice['profile']->id)
            ->and($original->caption)->toBe('original');
    })->with([
        'id and url' => [['id' => 'https://victim.example/notes/9', 'url' => 'https://victim.example/notes/9'], false],
        'url of an article' => [['type' => 'Article', 'url' => 'https://victim.example/notes/9'], true],
    ]);

    it('does not let an account overwrite a post by its neighbour', function () {
        $alice = aphRemote('victim.example', 'alice');
        $bob = aphRemote('victim.example', 'bob');
        aphSeedHosts();
        $original = Status::factory()->create([
            'profile_id' => $alice['profile']->id,
            'uri' => 'https://victim.example/notes/9',
            'url' => 'https://victim.example/notes/9',
            'object_url' => 'https://victim.example/notes/9',
            'caption' => 'original',
            'local' => false,
        ]);

        $stored = Helpers::storeStatus('https://victim.example/notes/9', $bob['profile'], aphNote([
            'id' => 'https://victim.example/notes/10',
            'url' => 'https://victim.example/notes/9',
            'attributedTo' => $bob['actor'],
        ]));

        expect($stored)->toBeNull()
            ->and($original->refresh()->caption)->toBe('original')
            ->and((int) $original->profile_id)->toBe((int) $alice['profile']->id);
    });

    it('still stores an ordinary post', function (array $overrides) {
        $mallory = aphRemote('evil.example', 'mallory');
        aphSeedHosts();
        aphServe(['https://evil.example/notes/1' => aphNote($overrides)]);

        $status = Helpers::statusFirstOrFetch('https://evil.example/notes/1');

        expect($status)->not->toBeNull()
            ->and((int) $status->profile_id)->toBe((int) $mallory['profile']->id);
    })->with([
        'plain' => [[]],
        'with a url' => [['url' => 'https://evil.example/@mallory/1']],
        'author as an object' => [['attributedTo' => [['type' => 'Person', 'id' => 'https://evil.example/users/mallory']]]],
    ]);
});

describe('fetching', function () {
    it('refuses a document that speaks for another server', function () {
        aphSeedHosts();
        aphServe(['https://evil.example/notes/1' => aphNote(['id' => 'https://victim.example/notes/1'])]);

        expect(ActivityPubFetchService::fetchRequest('https://evil.example/notes/1'))->toBeNull();
    });

    it('checks the id of deeply nested documents too', function () {
        aphSeedHosts();
        $nested = 'x';

        foreach (range(1, 100) as $level) {
            $nested = [$nested];
        }

        aphServe(['https://evil.example/notes/1' => aphNote(['id' => 'https://victim.example/notes/1', 'nested' => $nested])]);

        expect(ActivityPubFetchService::fetchRequest('https://evil.example/notes/1'))->toBeNull();
    });

    it('refuses a document reached through an open redirect', function (array $document) {
        aphSeedHosts();
        aphServe([
            'https://victim.example/redirect' => Http::response('', 302, ['Location' => 'https://evil.example/notes/1']),
            'https://evil.example/notes/1' => $document,
        ]);

        expect(ActivityPubFetchService::fetchRequest('https://victim.example/redirect'))->toBeNull();
    })->with([
        'claiming the first server' => [['id' => 'https://victim.example/users/alice', 'type' => 'Person']],
        'without an id' => [['type' => 'Person']],
    ]);

    it('follows a redirect to the www host of the same server', function () {
        aphSeedHosts();
        aphServe([
            'https://victim.example/users/alice' => Http::response('', 301, ['Location' => 'https://www.victim.example/users/alice']),
            'https://www.victim.example/users/alice' => ['id' => 'https://victim.example/users/alice', 'type' => 'Person'],
        ]);

        expect(ActivityPubFetchService::fetchRequest('https://victim.example/users/alice', true))->toHaveKey('id', 'https://victim.example/users/alice');
    });

    it('refuses a document over the size limit', function () {
        aphSeedHosts();
        aphServe(['https://evil.example/notes/1' => aphNote(['content' => str_repeat('a', 2 * 1024 * 1024)])]);

        expect(ActivityPubFetchService::fetchRequest('https://evil.example/notes/1'))->toBeNull();
    });

    it('drops a shared inbox on another server', function (mixed $sharedInbox, ?string $stored) {
        aphSeedHosts();
        aphServe(['https://evil.example/users/new' => [
            '@context' => 'https://www.w3.org/ns/activitystreams',
            'id' => 'https://evil.example/users/new',
            'type' => 'Person',
            'preferredUsername' => 'new',
            'inbox' => 'https://evil.example/users/new/inbox',
            'outbox' => 'https://evil.example/users/new/outbox',
            'endpoints' => ['sharedInbox' => $sharedInbox],
            'publicKey' => ['id' => 'https://evil.example/users/new#main-key', 'owner' => 'https://evil.example/users/new', 'publicKeyPem' => 'key'],
        ]]);

        $profile = Helpers::profileUpdateOrCreate('https://evil.example/users/new');

        expect($profile)->not->toBeNull()
            ->and($profile->sharedInbox)->toBe($stored);
    })->with([
        'same server' => ['https://evil.example/inbox', 'https://evil.example/inbox'],
        'another server' => ['https://victim.example/inbox', null],
        'this server' => [fn () => 'https://'.config('pixelfed.domain.app').'/f/inbox', null],
        'not a string' => [['https://evil.example/inbox'], null],
    ]);
});

describe('stories', function () {
    beforeEach(function () {
        Storage::fake(config('filesystems.default'));
    });

    it('stores a story from the account that sent it', function () {
        $mallory = aphRemote('evil.example', 'mallory');
        aphSeedHosts();

        aphStory($mallory['actor'])->handle();

        expect(Story::whereProfileId($mallory['profile']->id)->count())->toBe(1);
    });

    it('does not store a story for a remote account that did not send it', function () {
        aphRemote('evil.example', 'mallory');
        $alice = aphRemote('victim.example', 'alice');
        aphSeedHosts();

        aphStory($alice['actor'])->handle();

        expect(Story::count())->toBe(0);
    });

    it('does not store a story for a local account', function () {
        aphRemote('evil.example', 'mallory');
        $local = aphLocal();
        aphSeedHosts();

        aphStory($local->permalink())->handle();

        expect(Story::count())->toBe(0);
    });

    it('does not store a story with an id on another server', function () {
        $mallory = aphRemote('evil.example', 'mallory');
        aphSeedHosts();

        aphStory($mallory['actor'], ['id' => 'https://victim.example/stories/1'])->handle();

        expect(Story::count())->toBe(0);
    });
});

describe('announces', function () {
    function aphAnnounce(array $actor, Status $status, string $id = '1'): void
    {
        (new Inbox([], null, [
            '@context' => 'https://www.w3.org/ns/activitystreams',
            'id' => $actor['actor'].'/announces/'.$id,
            'type' => 'Announce',
            'actor' => $actor['actor'],
            'object' => $status->url(),
        ]))->handle();
    }

    it('does not share a post that is not public', function (string $scope, bool $follows) {
        $local = aphLocal();
        $mallory = aphRemote('evil.example', 'mallory');
        $status = Status::factory()->create(['profile_id' => $local->id, 'scope' => $scope, 'visibility' => $scope]);

        if ($follows) {
            Follower::create(['profile_id' => $mallory['profile']->id, 'following_id' => $local->id]);
        }

        aphSeedHosts();
        aphAnnounce($mallory, $status);

        expect(Status::whereReblogOfId($status->id)->exists())->toBeFalse()
            ->and((int) $status->refresh()->reblogs_count)->toBe(0);
    })->with([
        'private' => ['private', false],
        'private to a follower' => ['private', true],
        'direct' => ['direct', false],
    ]);

    it('counts a share once however often it is announced', function () {
        $local = aphLocal();
        $mallory = aphRemote('evil.example', 'mallory');
        $status = Status::factory()->create(['profile_id' => $local->id, 'scope' => 'public', 'visibility' => 'public']);
        aphSeedHosts();

        aphAnnounce($mallory, $status, '1');
        aphAnnounce($mallory, $status, '2');
        aphAnnounce($mallory, $status, '3');

        expect(Status::whereReblogOfId($status->id)->count())->toBe(1)
            ->and((int) $status->refresh()->reblogs_count)->toBe(1);
    });
});
