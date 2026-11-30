<?php

use App\Jobs\InboxPipeline\ActivityHandler;
use App\Jobs\InboxPipeline\InboxValidator;
use App\Jobs\InboxPipeline\InboxWorker;
use App\Jobs\ProfilePipeline\SigningActorDiscoveryPipeline;
use App\Models\ActorKey;
use App\Models\Profile;
use App\Models\User;
use App\Services\ActivityPubDeliveryService;
use App\Services\ActivityPubSignedFetchService;
use App\Services\ActorKeyService;
use App\Transformer\ActivityPub\ProfileTransformer;
use App\Util\ActivityPub\Helpers;
use App\Util\ActivityPub\HttpSignature;
use App\Util\ActivityPub\Signatures\ContentDigest;
use App\Util\ActivityPub\Signatures\KeyGenerator;
use App\Util\ActivityPub\Signatures\KeyMaterial;
use App\Util\ActivityPub\Signatures\KeyType;
use App\Util\ActivityPub\Signatures\Rfc9421;
use App\Util\ActivityPub\Signatures\SignatureAlgorithm;
use App\Util\ActivityPub\Signatures\SignatureFormat;
use App\Util\ActivityPub\Signatures\SignatureNegotiator;
use App\Util\ActivityPub\Signatures\SigningKey;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use League\Fractal\Manager;
use League\Fractal\Resource\Item;
use League\Fractal\Serializer\ArraySerializer;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Redis::spy();

    config([
        'instance.enable_cc' => false,
        'federation.activitypub.enabled' => true,
        'federation.activitypub.http_signatures.format' => 'cavage',
        'federation.activitypub.http_signatures.algorithm' => 'rsa-v1_5-sha256',
        'federation.activitypub.http_signatures.fallback' => true,
        'federation.activitypub.http_signatures.generate_keys' => true,
    ]);

    KeyGenerator::generateUsing(null);
});

afterEach(function () {
    KeyGenerator::generateUsing(null);
});

function hmsfInProduction(callable $fn): mixed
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

function hmsfSeedHosts(array $hosts = ['remote.example']): void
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

function hmsfLocalProfile(): Profile
{
    $user = User::factory()->create();
    $user->refresh();

    return $user->profile;
}

function hmsfStranger(string $domain, string $username): array
{
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    openssl_pkey_export($key, $private);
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

    return [
        'actor' => $actor,
        'private' => $private,
        'profile' => $profile,
        'key' => new SigningKey($actor.'#main-key', $private),
    ];
}

function hmsfFollowBody(string $actor, string $object): string
{
    return json_encode([
        '@context' => 'https://www.w3.org/ns/activitystreams',
        'id' => $actor.'/follows/'.uniqid(),
        'type' => 'Follow',
        'actor' => $actor,
        'object' => $object,
    ], JSON_UNESCAPED_SLASHES);
}

function hmsfSignedPost(SigningKey $key, string $path, string $body, array $components = ['@method', '@target-uri', 'content-type', 'content-digest'], array $options = []): array
{
    $url = rtrim(config('app.url'), '/').$path;
    $headers = [
        'host' => config('pixelfed.domain.app'),
        'content-type' => 'application/activity+json',
        'content-digest' => ContentDigest::header($body),
    ];

    $headers += Rfc9421::sign($key, 'POST', $url, $headers, $components, $options);

    return array_map(fn ($value) => [$value], array_change_key_case($headers, CASE_LOWER));
}

function hmsfMlDsaKey(SignatureAlgorithm $algorithm): string
{
    $oid = match ($algorithm) {
        SignatureAlgorithm::MlDsa44 => KeyType::OID_ML_DSA_44,
        SignatureAlgorithm::MlDsa65 => KeyType::OID_ML_DSA_65,
        SignatureAlgorithm::MlDsa87 => KeyType::OID_ML_DSA_87,
    };

    $der = "\x30\x34\x02\x01\x00\x30\x0b\x06\x09".hex2bin($oid)."\x04\x22\x80\x20".random_bytes(32);

    return "-----BEGIN PRIVATE KEY-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END PRIVATE KEY-----\n";
}

function hmsfPost($test, string $endpoint, array $headers, string $body)
{
    $server = ['CONTENT_TYPE' => 'application/activity+json'];

    foreach ($headers as $name => $value) {
        $server['HTTP_'.strtoupper(str_replace('-', '_', $name))] = is_array($value) ? $value[0] : $value;
    }

    return $test->call('POST', $endpoint, [], [], [], $server, $body);
}

describe('inbox envelope', function () {
    beforeEach(function () {
        Queue::fake();
        Http::fake();
        Cache::put('instances:banned:domains', [], 1209600);
    });

    it('queues an inbox post with a fresh RFC 9421 signature', function (string $endpoint, string $job) {
        $local = hmsfLocalProfile();
        $endpoint = str_replace('{username}', $local->username, $endpoint);
        $key = new SigningKey('https://remote.example/users/alice#main-key', hmsfStranger('remote.example', 'alice')['private']);
        $body = hmsfFollowBody('https://remote.example/users/alice', $local->permalink());

        hmsfPost($this, $endpoint, hmsfSignedPost($key, $endpoint, $body), $body)->assertOk();

        Queue::assertPushed($job, 1);
    })->with([
        ['/f/inbox', InboxWorker::class],
        ['/users/{username}/inbox', InboxValidator::class],
    ]);

    it('rejects RFC 9421 signatures that are stale, from the future or do not cover the target', function (array $components, array $options) {
        $local = hmsfLocalProfile();
        $endpoint = "/users/{$local->username}/inbox";
        $key = new SigningKey('https://remote.example/users/alice#main-key', hmsfStranger('remote.example', 'alice')['private']);
        $body = hmsfFollowBody('https://remote.example/users/alice', $local->permalink());

        hmsfPost($this, $endpoint, hmsfSignedPost($key, $endpoint, $body, $components, $options), $body)->assertUnauthorized();

        Queue::assertNotPushed(InboxValidator::class);
    })->with([
        'stale' => [['@method', '@target-uri', 'content-digest'], ['created' => time() - 86400]],
        'future' => [['@method', '@target-uri', 'content-digest'], ['created' => time() + 7200]],
        'expired' => [['@method', '@target-uri', 'content-digest'], ['created' => time() - 7300, 'expires' => time() - 7200]],
        'no target' => [['@method', 'content-digest'], []],
        'no method' => [['@target-uri', 'content-digest'], []],
    ]);
});

describe('inbox verification', function () {
    beforeEach(function () {
        Queue::fake();
    });

    it('verifies an RFC 9421 signed activity on the user inbox and learns the format', function () {
        $local = hmsfLocalProfile();
        $alice = hmsfStranger('remote.example', 'alice');
        hmsfSeedHosts();

        $path = "/users/{$local->username}/inbox";
        $body = hmsfFollowBody($alice['actor'], $local->permalink());
        $headers = hmsfSignedPost($alice['key'], $path, $body);

        hmsfInProduction(fn () => (new InboxValidator($local->username, $headers, $body))->handle());

        expect(Queue::pushed(ActivityHandler::class))->not->toBeEmpty()
            ->and(SignatureNegotiator::preferred('https://remote.example/inbox'))->toBe(SignatureFormat::Rfc9421);
    });

    it('verifies an RFC 9421 signed activity on the shared inbox without a Date header', function () {
        $local = hmsfLocalProfile();
        $alice = hmsfStranger('remote.example', 'alice');
        hmsfSeedHosts();

        $body = hmsfFollowBody($alice['actor'], $local->permalink());
        $headers = hmsfSignedPost($alice['key'], '/f/inbox', $body);
        unset($headers['date']);

        hmsfInProduction(fn () => (new InboxWorker($headers, $body))->handle());

        expect(Queue::pushed(ActivityHandler::class))->not->toBeEmpty();
    });

    it('rejects an RFC 9421 activity signed by another account on the same host', function () {
        $local = hmsfLocalProfile();
        $alice = hmsfStranger('remote.example', 'alice');
        $mallory = hmsfStranger('remote.example', 'mallory');
        hmsfSeedHosts();

        $body = hmsfFollowBody($alice['actor'], $local->permalink());
        $headers = hmsfSignedPost($mallory['key'], '/f/inbox', $body);

        hmsfInProduction(fn () => (new InboxWorker($headers, $body))->handle());

        expect(Queue::pushed(ActivityHandler::class))->toBeEmpty();
    });

    it('rejects an RFC 9421 activity whose body does not match the content digest', function () {
        $local = hmsfLocalProfile();
        $alice = hmsfStranger('remote.example', 'alice');
        hmsfSeedHosts();

        $body = hmsfFollowBody($alice['actor'], $local->permalink());
        $headers = hmsfSignedPost($alice['key'], '/f/inbox', $body);
        $tampered = str_replace('Follow', 'Block', $body);

        hmsfInProduction(fn () => (new InboxWorker($headers, $tampered))->handle());

        expect(Queue::pushed(ActivityHandler::class))->toBeEmpty();
    });

    it('rejects an RFC 9421 activity signed for a different inbox', function () {
        $local = hmsfLocalProfile();
        $alice = hmsfStranger('remote.example', 'alice');
        hmsfSeedHosts();

        $body = hmsfFollowBody($alice['actor'], $local->permalink());
        $headers = hmsfSignedPost($alice['key'], '/users/someone-else/inbox', $body);

        hmsfInProduction(fn () => (new InboxValidator($local->username, $headers, $body))->handle());

        expect(Queue::pushed(ActivityHandler::class))->toBeEmpty();
    });

    it('verifies an ML-DSA signature with a key from the actor assertionMethod', function (SignatureAlgorithm $algorithm, string $base) {
        if (! $algorithm->isSupported()) {
            $this->markTestSkipped('ML-DSA needs PHP linked against OpenSSL 3.5 or newer.');
        }

        $local = hmsfLocalProfile();
        $alice = hmsfStranger('remote.example', 'alice');
        hmsfSeedHosts();

        $private = hmsfMlDsaKey($algorithm);
        $public = openssl_pkey_get_details(openssl_pkey_get_private($private))['key'];

        ActorKeyService::syncRemote($alice['profile'], [
            'id' => $alice['actor'],
            'assertionMethod' => [[
                'id' => $alice['actor'].'#'.$algorithm->keyFragment(),
                'type' => 'Multikey',
                'controller' => $alice['actor'],
                'publicKeyMultibase' => KeyMaterial::toMultibase($public, $base),
            ]],
        ]);

        expect(ActorKey::where('key_id', $alice['actor'].'#'.$algorithm->keyFragment())->value('public_key_multibase'))->toStartWith($base);

        $key = new SigningKey($alice['actor'].'#'.$algorithm->keyFragment(), $private, $algorithm);
        $body = hmsfFollowBody($alice['actor'], $local->permalink());
        $headers = hmsfSignedPost($key, '/f/inbox', $body);

        hmsfInProduction(fn () => (new InboxWorker($headers, $body))->handle());

        expect(Queue::pushed(ActivityHandler::class))->not->toBeEmpty();
    })->with([
        'ml-dsa-44' => SignatureAlgorithm::MlDsa44,
        'ml-dsa-65' => SignatureAlgorithm::MlDsa65,
        'ml-dsa-87' => SignatureAlgorithm::MlDsa87,
    ])->with([
        'base64url' => 'u',
        'base58btc' => 'z',
    ]);

    it('rejects a key the actor has not published yet and refreshes the actor', function () {
        $local = hmsfLocalProfile();
        $alice = hmsfStranger('remote.example', 'alice');
        hmsfSeedHosts();

        $edKey = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_ED25519]);
        openssl_pkey_export($edKey, $private);
        $key = new SigningKey($alice['actor'].'#ed25519-key', $private, SignatureAlgorithm::Ed25519);
        $body = hmsfFollowBody($alice['actor'], $local->permalink());
        $headers = hmsfSignedPost($key, '/f/inbox', $body);

        hmsfInProduction(fn () => (new InboxWorker($headers, $body))->handle());

        expect(Queue::pushed(ActivityHandler::class))->toBeEmpty();
        Queue::assertPushed(SigningActorDiscoveryPipeline::class, fn ($job) => true);
    });

    it('still verifies draft-cavage signed activities', function () {
        $local = hmsfLocalProfile();
        $alice = hmsfStranger('remote.example', 'alice');
        hmsfSeedHosts();

        $body = hmsfFollowBody($alice['actor'], $local->permalink());
        $url = rtrim(config('app.url'), '/').'/f/inbox';
        $headers = HttpSignature::signWith($alice['key'], SignatureFormat::Cavage, 'post', $url, $body, ['Content-Type' => 'application/activity+json']);
        $headers = array_map(fn ($value) => [$value], array_change_key_case($headers, CASE_LOWER));

        hmsfInProduction(fn () => (new InboxWorker($headers, $body))->handle());

        expect(Queue::pushed(ActivityHandler::class))->not->toBeEmpty()
            ->and(SignatureNegotiator::preferred('https://remote.example/inbox'))->toBe(SignatureFormat::Cavage);
    });
});

describe('signed fetch', function () {
    it('verifies an RFC 9421 signed GET', function () {
        $alice = hmsfStranger('remote.example', 'alice');
        hmsfSeedHosts();

        $url = rtrim(config('app.url'), '/').'/users/bob/followers_synchronization';
        $headers = Rfc9421::sign($alice['key'], 'GET', $url, [], ['@method', '@target-uri']);
        $request = Request::create($url, 'GET', server: [
            'HTTP_SIGNATURE_INPUT' => $headers['Signature-Input'],
            'HTTP_SIGNATURE' => $headers['Signature'],
        ]);

        expect(ActivityPubSignedFetchService::verify($request)?->id)->toBe($alice['profile']->id);

        $other = Request::create(rtrim(config('app.url'), '/').'/users/carol/followers_synchronization', 'GET', server: [
            'HTTP_SIGNATURE_INPUT' => $headers['Signature-Input'],
            'HTTP_SIGNATURE' => $headers['Signature'],
        ]);

        expect(ActivityPubSignedFetchService::verify($other))->toBeNull();
    });
});

describe('actor keys', function () {
    it('ingests FEP-521a Multikeys only when they belong to the actor document', function () {
        $alice = hmsfStranger('remote.example', 'alice');
        $edKey = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_ED25519]);
        $multibase = KeyMaterial::toMultibase(openssl_pkey_get_details($edKey)['key']);

        ActorKeyService::syncRemote($alice['profile'], [
            'id' => $alice['actor'],
            'assertionMethod' => [
                ['id' => $alice['actor'].'#ed25519-key', 'type' => 'Multikey', 'controller' => $alice['actor'], 'publicKeyMultibase' => $multibase],
                ['id' => 'https://remote.example/users/bob#ed25519-key', 'type' => 'Multikey', 'controller' => $alice['actor'], 'publicKeyMultibase' => $multibase],
                ['id' => $alice['actor'].'#other', 'type' => 'Multikey', 'controller' => 'https://remote.example/users/bob', 'publicKeyMultibase' => $multibase],
                ['id' => $alice['actor'].'#broken', 'type' => 'Multikey', 'controller' => $alice['actor'], 'publicKeyMultibase' => 'z123'],
                'https://remote.example/users/alice#string-reference',
            ],
        ]);

        $keys = ActorKey::where('profile_id', $alice['profile']->id)->get();

        expect($keys)->toHaveCount(1)
            ->and($keys->first()->key_id)->toBe($alice['actor'].'#ed25519-key')
            ->and($keys->first()->algorithm)->toBe('ed25519')
            ->and(ActorKeyService::profileForKeyId($alice['actor'].'#ed25519-key', true)?->id)->toBe($alice['profile']->id);

        ActorKeyService::syncRemote($alice['profile'], ['id' => $alice['actor']]);

        expect(ActorKey::where('profile_id', $alice['profile']->id)->count())->toBe(0);
    });

    it('does not let one actor claim another actor key id', function () {
        $alice = hmsfStranger('remote.example', 'alice');
        $mallory = hmsfStranger('remote.example', 'mallory');
        $edKey = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_ED25519]);
        $multibase = KeyMaterial::toMultibase(openssl_pkey_get_details($edKey)['key']);
        $method = ['id' => $alice['actor'].'#ed25519-key', 'type' => 'Multikey', 'controller' => $alice['actor'], 'publicKeyMultibase' => $multibase];

        ActorKeyService::syncRemote($alice['profile'], ['id' => $alice['actor'], 'assertionMethod' => [$method]]);
        ActorKeyService::syncRemote($mallory['profile'], ['id' => $mallory['actor'], 'assertionMethod' => [$method + ['controller' => $mallory['actor']]]]);

        expect(ActorKey::where('key_id', $alice['actor'].'#ed25519-key')->value('profile_id'))->toBe($alice['profile']->id);
    });

    it('publishes local keys as assertionMethod Multikeys', function () {
        $profile = hmsfLocalProfile();
        $key = ActorKeyService::generate($profile, SignatureAlgorithm::Ed25519);
        $actor = (new Manager)->setSerializer(new ArraySerializer)->createData(new Item($profile, new ProfileTransformer))->toArray();

        expect($key->key_id)->toBe($profile->permalink('#ed25519-key'))
            ->and($actor['assertionMethod'])->toHaveCount(1)
            ->and($actor['assertionMethod'][0])->toMatchArray([
                'id' => $key->key_id,
                'type' => 'Multikey',
                'controller' => $profile->permalink(),
            ])
            ->and($actor['assertionMethod'][0]['publicKeyMultibase'])->toStartWith('z')
            ->and(KeyMaterial::fromMultibase($actor['assertionMethod'][0]['publicKeyMultibase'])[0])->toBe(KeyType::Ed25519)
            ->and($actor['@context'])->toContain(ActorKeyService::MULTIKEY_CONTEXT)
            ->and(end($actor['@context']))->toHaveKey('assertionMethod')
            ->and($actor['publicKey']['id'])->toBe($profile->permalink('#main-key'));
    });

    it('publishes local ML-DSA keys as base64url Multikeys', function () {
        if (! SignatureAlgorithm::MlDsa65->isSupported()) {
            $this->markTestSkipped('ML-DSA needs PHP linked against OpenSSL 3.5 or newer.');
        }

        KeyGenerator::generateUsing(fn (SignatureAlgorithm $algorithm) => KeyGenerator::finalize($algorithm, hmsfMlDsaKey($algorithm)));

        $profile = hmsfLocalProfile();
        $key = ActorKeyService::generate($profile, SignatureAlgorithm::MlDsa65);
        KeyGenerator::generateUsing(null);
        $ed25519 = ActorKeyService::generate($profile, SignatureAlgorithm::Ed25519);
        $actor = (new Manager)->setSerializer(new ArraySerializer)->createData(new Item($profile, new ProfileTransformer))->toArray();
        $published = collect($actor['assertionMethod'])->keyBy('id');

        expect($key->public_key_multibase)->toStartWith('ukS')
            ->and($published[$key->key_id]['publicKeyMultibase'])->toBe($key->public_key_multibase)
            ->and(KeyMaterial::fromMultibase($published[$key->key_id]['publicKeyMultibase'])[0])->toBe(KeyType::MlDsa65)
            ->and(KeyMaterial::rawPublicKey(KeyMaterial::fromMultibase($published[$key->key_id]['publicKeyMultibase'])[1]))->toBe(KeyMaterial::rawPublicKey($key->public_key))
            ->and($published[$ed25519->key_id]['publicKeyMultibase'])->toStartWith('z');
    });

    it('rotates a local key to a new key id', function () {
        $profile = hmsfLocalProfile();
        $first = ActorKeyService::generate($profile, SignatureAlgorithm::Ed25519);
        $second = ActorKeyService::generate($profile, SignatureAlgorithm::Ed25519, true);

        expect($second->key_id)->not->toBe($first->key_id)
            ->and(ActorKey::find($first->id))->toBeNull()
            ->and(ActorKeyService::publishedKeys($profile))->toHaveCount(1);
    });
});

describe('outgoing signatures', function () {
    it('signs RFC 9421 requests with the configured algorithm', function () {
        config([
            'federation.activitypub.http_signatures.format' => 'rfc9421',
            'federation.activitypub.http_signatures.algorithm' => 'ed25519',
        ]);

        $profile = hmsfLocalProfile();
        $body = '{"type":"Like"}';
        $url = 'https://remote.example/inbox';
        $headers = [];

        foreach (HttpSignature::sign($profile, $url, $body, ['Content-Type' => 'application/activity+json', 'User-Agent' => 'test']) as $line) {
            [$name, $value] = explode(': ', $line, 2);
            $headers[$name] = $value;
        }

        $signature = HttpSignature::inspect($headers);
        $key = ActorKey::where('key_id', $signature->keyId)->first();

        expect($signature->format)->toBe(SignatureFormat::Rfc9421)
            ->and($signature->algorithm)->toBe('ed25519')
            ->and($signature->keyId)->toBe($profile->permalink('#ed25519-key'))
            ->and($signature->covered)->toBe(['@method', '@target-uri', 'content-digest', 'content-type'])
            ->and($headers)->not->toHaveKey('Digest')
            ->and(HttpSignature::verifyRequest($key->verificationKey(), $signature, $headers, 'post', $url, $body))->toBeTrue();
    });

    it('falls back to the RSA main key when no key exists for the configured algorithm', function () {
        config([
            'federation.activitypub.http_signatures.format' => 'rfc9421',
            'federation.activitypub.http_signatures.algorithm' => 'ml-dsa-65',
            'federation.activitypub.http_signatures.generate_keys' => false,
        ]);

        $profile = hmsfLocalProfile();
        $key = ActorKeyService::signingKey($profile, SignatureFormat::Rfc9421);

        expect($key->algorithm)->toBe(SignatureAlgorithm::RsaV15Sha256)
            ->and($key->keyId)->toBe($profile->keyId())
            ->and(ActorKeyService::signingKey($profile, SignatureFormat::Cavage)->algorithm)->toBe(SignatureAlgorithm::RsaV15Sha256);
    });

    it('keeps draft-cavage with rsa-sha256 as the default', function () {
        $profile = hmsfLocalProfile();
        $lines = HttpSignature::sign($profile, 'https://remote.example/inbox', '{}');
        $signature = collect($lines)->first(fn ($line) => str_starts_with($line, 'Signature: '));

        expect($signature)->toContain('algorithm="rsa-sha256"')
            ->and($signature)->toContain('keyId="'.$profile->keyId().'"')
            ->and(collect($lines)->contains(fn ($line) => str_starts_with($line, 'Signature-Input')))->toBeFalse();
    });

    it('retries with RFC 9421 when a remote rejects a cavage signature and remembers the host', function () {
        $profile = hmsfLocalProfile();
        hmsfSeedHosts();

        Http::fake([
            'https://remote.example/users/bob/inbox' => Http::sequence()->push('', 401)->push('', 202)->push('', 202),
        ]);

        $response = hmsfInProduction(fn () => ActivityPubDeliveryService::queue()
            ->from($profile)
            ->to('https://remote.example/users/bob/inbox')
            ->payload(['type' => 'Like', 'actor' => $profile->permalink()])
            ->deliver());

        $requests = Http::recorded();

        expect($response->status())->toBe(202)
            ->and($requests)->toHaveCount(2)
            ->and($requests[0][0]->hasHeader('Signature-Input'))->toBeFalse()
            ->and($requests[1][0]->hasHeader('Signature-Input'))->toBeTrue()
            ->and($requests[1][0]->hasHeader('Content-Digest'))->toBeTrue()
            ->and(SignatureNegotiator::preferred('https://remote.example/users/bob/inbox'))->toBe(SignatureFormat::Rfc9421);

        hmsfInProduction(fn () => ActivityPubDeliveryService::queue()
            ->from($profile)
            ->to('https://remote.example/users/bob/inbox')
            ->payload(['type' => 'Like', 'actor' => $profile->permalink()])
            ->deliver());

        expect(Http::recorded())->toHaveCount(3)
            ->and(Http::recorded()[2][0]->hasHeader('Signature-Input'))->toBeTrue();
    });

    it('does not retry when fallback is disabled', function () {
        config(['federation.activitypub.http_signatures.fallback' => false]);

        $profile = hmsfLocalProfile();
        hmsfSeedHosts();

        Http::fake(['https://remote.example/users/bob/inbox' => Http::response('', 401)]);

        hmsfInProduction(fn () => ActivityPubDeliveryService::queue()
            ->from($profile)
            ->to('https://remote.example/users/bob/inbox')
            ->payload(['type' => 'Like', 'actor' => $profile->permalink()])
            ->deliver());

        expect(Http::recorded())->toHaveCount(1)
            ->and(SignatureNegotiator::preferred('https://remote.example/users/bob/inbox'))->toBe(SignatureFormat::Cavage);
    });

    it('retries rejected signatures in pooled deliveries', function () {
        $profile = hmsfLocalProfile();
        hmsfSeedHosts(['remote.example', 'other.example']);

        Http::fake([
            'https://remote.example/inbox' => Http::sequence()->push('', 401)->push('', 202),
            'https://other.example/inbox' => Http::response('', 202),
        ]);

        $result = hmsfInProduction(fn () => ActivityPubDeliveryService::pool($profile, [
            'https://remote.example/inbox',
            'https://other.example/inbox',
        ], ['type' => 'Like', 'actor' => $profile->permalink()]));

        expect($result['delivered'])->toBe(2)
            ->and($result['rejected'])->toBe(0)
            ->and(collect(Http::recorded())->filter(fn ($pair) => $pair[0]->url() === 'https://remote.example/inbox'))->toHaveCount(2)
            ->and(SignatureNegotiator::preferred('https://remote.example/inbox'))->toBe(SignatureFormat::Rfc9421)
            ->and(SignatureNegotiator::preferred('https://other.example/inbox'))->toBe(SignatureFormat::Cavage);
    });

    it('falls back to cavage after a remembered RFC 9421 host starts rejecting it', function () {
        $profile = hmsfLocalProfile();
        hmsfSeedHosts();
        SignatureNegotiator::remember('https://remote.example/inbox', SignatureFormat::Rfc9421);

        Http::fake(['https://remote.example/inbox' => Http::sequence()->push('', 401)->push('', 202)]);

        hmsfInProduction(fn () => ActivityPubDeliveryService::queue()
            ->from($profile)
            ->to('https://remote.example/inbox')
            ->payload(['type' => 'Like', 'actor' => $profile->permalink()])
            ->deliver());

        expect(Http::recorded()[0][0]->hasHeader('Signature-Input'))->toBeTrue()
            ->and(Http::recorded()[1][0]->hasHeader('Signature-Input'))->toBeFalse()
            ->and(SignatureNegotiator::preferred('https://remote.example/inbox'))->toBe(SignatureFormat::Cavage);
    });
});
