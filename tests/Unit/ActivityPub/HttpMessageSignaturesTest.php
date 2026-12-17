<?php

use App\Util\ActivityPub\Signatures\Base58;
use App\Util\ActivityPub\Signatures\ContentDigest;
use App\Util\ActivityPub\Signatures\KeyMaterial;
use App\Util\ActivityPub\Signatures\KeyType;
use App\Util\ActivityPub\Signatures\Rfc9421;
use App\Util\ActivityPub\Signatures\Sf\ByteSequence;
use App\Util\ActivityPub\Signatures\Sf\InnerList;
use App\Util\ActivityPub\Signatures\Sf\Item;
use App\Util\ActivityPub\Signatures\Sf\Parser;
use App\Util\ActivityPub\Signatures\Sf\Serializer;
use App\Util\ActivityPub\Signatures\Sf\Token;
use App\Util\ActivityPub\Signatures\SignatureAlgorithm;
use App\Util\ActivityPub\Signatures\SigningKey;
use App\Util\ActivityPub\Signatures\VerificationKey;

const HMS_ED25519_PRIVATE = "-----BEGIN PRIVATE KEY-----\nMC4CAQAwBQYDK2VwBCIEIJ+DYvh6SEqVTm50DFtMDoQikTmiCqirVv9mWG9qfSnF\n-----END PRIVATE KEY-----\n";

const HMS_MLDSA44_SIGNATURE = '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';

function hmsRfcRequestHeaders(): array
{
    return [
        'host' => ['example.com'],
        'date' => ['Tue, 20 Apr 2021 02:07:55 GMT'],
        'content-type' => ['application/json'],
        'content-digest' => ['sha-512=:WZDPaVn/7XgHaAy8pmojAkGWoRx2UFChF41A2svX+TaPm+AbwAgBWnrIiYllu7BNNyealdVLvRwEmTHWXvJwew==:'],
        'content-length' => ['18'],
    ];
}

function hmsRsaKeys(): array
{
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    openssl_pkey_export($key, $private);

    return [$private, openssl_pkey_get_details($key)['key']];
}

function hmsMlDsaSeedKey(SignatureAlgorithm $algorithm, string $seedHex): string
{
    $oid = match ($algorithm) {
        SignatureAlgorithm::MlDsa44 => KeyType::OID_ML_DSA_44,
        SignatureAlgorithm::MlDsa65 => KeyType::OID_ML_DSA_65,
        SignatureAlgorithm::MlDsa87 => KeyType::OID_ML_DSA_87,
    };

    $der = "\x30\x34\x02\x01\x00\x30\x0b\x06\x09".hex2bin($oid)."\x04\x22\x80\x20".hex2bin($seedHex);

    return "-----BEGIN PRIVATE KEY-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END PRIVATE KEY-----\n";
}

function hmsSkipWithoutMlDsa(): void
{
    if (! SignatureAlgorithm::MlDsa44->isSupported()) {
        test()->markTestSkipped('ML-DSA needs PHP linked against OpenSSL 3.5 or newer.');
    }
}

it('round trips structured field dictionaries', function () {
    $header = 'sig1=("@method" "@target-uri" "content-digest");created=1618884473;keyid="test-key";alg="rsa-v1_5-sha256", sig2=:AQID:;tag=t, flag';
    $parsed = Parser::dictionary($header);

    expect($parsed['sig1'])->toBeInstanceOf(InnerList::class)
        ->and($parsed['sig1']->parameter('created'))->toBe(1618884473)
        ->and($parsed['sig1']->parameter('keyid'))->toBe('test-key')
        ->and($parsed['sig2']->value)->toBeInstanceOf(ByteSequence::class)
        ->and($parsed['sig2']->value->value)->toBe("\x01\x02\x03")
        ->and($parsed['sig2']->parameter('tag'))->toBeInstanceOf(Token::class)
        ->and($parsed['flag']->value)->toBeTrue()
        ->and(Serializer::dictionary($parsed))->toBe($header);
});

it('rejects malformed structured fields', function (string $header) {
    expect(fn () => Parser::dictionary($header))->toThrow(InvalidArgumentException::class);
})->with([
    'trailing comma' => 'a=1,',
    'unterminated string' => 'a="abc',
    'unterminated list' => 'a=("x" "y"',
    'bad key' => 'A=1',
    'bad byte sequence' => 'a=:not base64!:',
    'bad escape' => 'a="\\n"',
    'integer too long' => 'a=1234567890123456',
]);

it('serializes byte sequences and strings', function () {
    expect(Serializer::item(new Item(new ByteSequence('hello'))))->toBe(':aGVsbG8=:')
        ->and(Serializer::item(new Item('a "quoted" \\ value')))->toBe('"a \\"quoted\\" \\\\ value"');
});

it('creates and checks RFC 9530 content digests', function () {
    $body = '{"hello": "world"}';

    expect(ContentDigest::header($body))->toBe('sha-256=:X48E9qOokqqrvdts8nOJRJN3OWDUoyWxBf7kbu9DBPE=:')
        ->and(ContentDigest::verify(ContentDigest::header($body), $body))->toBeTrue()
        ->and(ContentDigest::verify(hmsRfcRequestHeaders()['content-digest'][0], $body))->toBeTrue()
        ->and(ContentDigest::verify(ContentDigest::header($body), $body.' '))->toBeFalse()
        ->and(ContentDigest::verify('md5=:AAAA:', $body))->toBeFalse()
        ->and(ContentDigest::verify(null, $body))->toBeFalse();
});

it('verifies the RFC 9421 B.2.6 ed25519 example', function () {
    $headers = hmsRfcRequestHeaders() + [
        'signature-input' => ['sig-b26=("date" "@method" "@path" "@authority" "content-type" "content-length");created=1618884473;keyid="test-key-ed25519"'],
        'signature' => ['sig-b26=:wqcAqbmYJ2ji2glfAMaRy4gruYYnx2nEFN2HN6jrnDnQCK1u02Gb04v9EDgwUPiu4A0w6vuQv5lIp5WPpBKRCw==:'],
    ];

    $public = openssl_pkey_get_details(openssl_pkey_get_private(HMS_ED25519_PRIVATE))['key'];
    $signature = Rfc9421::inspect($headers);
    $options = ['now' => 1618884473, 'require_target' => false, 'require_digest' => false, 'accepted' => SignatureAlgorithm::cases()];

    expect($signature)->not->toBeNull()
        ->and($signature->label)->toBe('sig-b26')
        ->and(Rfc9421::verify($signature, new VerificationKey('test-key-ed25519', $public), 'POST', 'https://example.com/foo?param=Value&Pet=dog', $headers, '{"hello": "world"}', $options))->toBeTrue()
        ->and(Rfc9421::verify($signature, new VerificationKey('test-key-ed25519', $public), 'PUT', 'https://example.com/foo?param=Value&Pet=dog', $headers, '{"hello": "world"}', $options))->toBeFalse();

    $base = Rfc9421::signatureBase($signature->input, 'POST', 'https://example.com/foo?param=Value&Pet=dog', Rfc9421::normalizeHeaders($headers));

    expect(base64_encode(SignatureAlgorithm::Ed25519->sign($base, HMS_ED25519_PRIVATE)))
        ->toBe('wqcAqbmYJ2ji2glfAMaRy4gruYYnx2nEFN2HN6jrnDnQCK1u02Gb04v9EDgwUPiu4A0w6vuQv5lIp5WPpBKRCw==');
});

it('signs and verifies an ActivityPub style POST with rsa-v1_5-sha256', function () {
    [$private, $public] = hmsRsaKeys();
    $body = '{"type":"Follow"}';
    $url = 'https://remote.example/users/bob/inbox';
    $headers = ['Content-Type' => 'application/activity+json', 'Content-Digest' => ContentDigest::header($body)];
    $headers += Rfc9421::sign(new SigningKey('https://local.example/users/alice#main-key', $private), 'POST', $url, $headers, ['@method', '@target-uri', 'content-type', 'content-digest']);

    expect($headers['Signature-Input'])->toStartWith('sig1=("@method" "@target-uri" "content-type" "content-digest");created=')
        ->and($headers['Signature-Input'])->toContain(';keyid="https://local.example/users/alice#main-key";alg="rsa-v1_5-sha256"');

    $signature = Rfc9421::inspect($headers);
    $key = new VerificationKey('https://local.example/users/alice#main-key', $public);

    expect(Rfc9421::verify($signature, $key, 'POST', $url, $headers, $body))->toBeTrue()
        ->and(Rfc9421::verify($signature, $key, 'POST', $url, $headers, $body.'x'))->toBeFalse()
        ->and(Rfc9421::verify($signature, $key, 'POST', 'https://remote.example/users/carol/inbox', $headers, $body))->toBeFalse()
        ->and(Rfc9421::verify($signature, new VerificationKey('https://local.example/users/alice#other-key', $public), 'POST', $url, $headers, $body))->toBeFalse()
        ->and(Rfc9421::verify($signature, $key, 'POST', $url, $headers, $body, ['accepted' => [SignatureAlgorithm::Ed25519]]))->toBeFalse();
});

it('requires the target, content digest and a fresh created parameter', function () {
    [$private, $public] = hmsRsaKeys();
    $body = '{"type":"Like"}';
    $url = 'https://remote.example/inbox';
    $key = new SigningKey('https://local.example/actor#main-key', $private);
    $verify = new VerificationKey('https://local.example/actor#main-key', $public);
    $headers = ['Content-Digest' => ContentDigest::header($body)];

    $noTarget = $headers + Rfc9421::sign($key, 'POST', $url, $headers, ['content-digest']);
    $noDigest = Rfc9421::sign($key, 'POST', $url, [], ['@method', '@target-uri']);
    $stale = $headers + Rfc9421::sign($key, 'POST', $url, $headers, ['@method', '@target-uri', 'content-digest'], ['created' => time() - 90000]);
    $future = $headers + Rfc9421::sign($key, 'POST', $url, $headers, ['@method', '@target-uri', 'content-digest'], ['created' => time() + 7200]);
    $expired = $headers + Rfc9421::sign($key, 'POST', $url, $headers, ['@method', '@target-uri', 'content-digest'], ['created' => time() - 7300, 'expires' => time() - 7200]);

    expect(Rfc9421::verify(Rfc9421::inspect($noTarget), $verify, 'POST', $url, $noTarget, $body))->toBeFalse()
        ->and(Rfc9421::verify(Rfc9421::inspect($noDigest), $verify, 'POST', $url, $noDigest, $body))->toBeFalse()
        ->and(Rfc9421::verify(Rfc9421::inspect($stale), $verify, 'POST', $url, $stale, $body))->toBeFalse()
        ->and(Rfc9421::verify(Rfc9421::inspect($future), $verify, 'POST', $url, $future, $body))->toBeFalse()
        ->and(Rfc9421::verify(Rfc9421::inspect($expired), $verify, 'POST', $url, $expired, $body))->toBeFalse()
        ->and(Rfc9421::verify(Rfc9421::inspect($expired), $verify, 'POST', $url, $expired, $body, ['check_expires' => false]))->toBeTrue();
});

it('rejects unsupported component parameters and duplicate components', function () {
    [$private, $public] = hmsRsaKeys();
    $url = 'https://remote.example/users/bob';
    $verify = new VerificationKey('k', $public);
    $headers = Rfc9421::sign(new SigningKey('k', $private), 'GET', $url, [], ['@method', '@target-uri']);
    $headers['Signature-Input'] = str_replace('"@target-uri"', '"@target-uri";sf', $headers['Signature-Input']);
    $duplicate = ['Signature-Input' => 'sig1=("@method" "@method" "@target-uri");created='.time().';keyid="k"', 'Signature' => 'sig1=:AAAA:'];

    expect(Rfc9421::verify(Rfc9421::inspect($headers), $verify, 'GET', $url, $headers, null))->toBeFalse()
        ->and(Rfc9421::verify(Rfc9421::inspect($duplicate), $verify, 'GET', $url, $duplicate, null))->toBeFalse();
});

it('binds algorithms to key types', function () {
    [$private, $public] = hmsRsaKeys();
    $signature = SignatureAlgorithm::RsaV15Sha256->sign('message', $private);

    expect(SignatureAlgorithm::RsaV15Sha256->verify('message', $signature, $public))->toBeTrue()
        ->and(SignatureAlgorithm::RsaPssSha512->verify('message', $signature, $public))->toBeFalse()
        ->and(SignatureAlgorithm::Ed25519->verify('message', $signature, $public))->toBeFalse()
        ->and((new VerificationKey('k', $public))->resolveAlgorithm('ed25519', SignatureAlgorithm::cases()))->toBeNull()
        ->and((new VerificationKey('k', $public))->resolveAlgorithm(null, SignatureAlgorithm::cases()))->toBe(SignatureAlgorithm::RsaV15Sha256)
        ->and((new VerificationKey('k', $public, SignatureAlgorithm::RsaV15Sha256))->resolveAlgorithm('rsa-pss-sha512', SignatureAlgorithm::cases()))->toBeNull()
        ->and((new VerificationKey('k', $public))->resolveAlgorithm('hmac-sha256', SignatureAlgorithm::cases()))->toBeNull();

    expect(fn () => SignatureAlgorithm::Ed25519->sign('message', $private))->toThrow(RuntimeException::class);
});

it('signs and verifies rsa-pss-sha512, ecdsa and ed25519', function () {
    [$rsaPrivate, $rsaPublic] = hmsRsaKeys();
    $pss = SignatureAlgorithm::RsaPssSha512->sign('message', $rsaPrivate);

    expect(SignatureAlgorithm::RsaPssSha512->verify('message', $pss, $rsaPublic))->toBeTrue()
        ->and(SignatureAlgorithm::RsaV15Sha256->verify('message', $pss, $rsaPublic))->toBeFalse();

    foreach (['prime256v1' => SignatureAlgorithm::EcdsaP256Sha256, 'secp384r1' => SignatureAlgorithm::EcdsaP384Sha384] as $curve => $algorithm) {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => $curve]);
        openssl_pkey_export($key, $private);
        $public = openssl_pkey_get_details($key)['key'];
        $signature = $algorithm->sign('message', $private);

        expect(strlen($signature))->toBe($algorithm->signatureLength())
            ->and($algorithm->verify('message', $signature, $public))->toBeTrue()
            ->and($algorithm->verify('other', $signature, $public))->toBeFalse();
    }

    $public = openssl_pkey_get_details(openssl_pkey_get_private(HMS_ED25519_PRIVATE))['key'];
    $signature = SignatureAlgorithm::Ed25519->sign('message', HMS_ED25519_PRIVATE);

    expect(SignatureAlgorithm::Ed25519->verify('message', $signature, $public))->toBeTrue();
});

it('encodes and decodes FEP-521a multikeys', function () {
    $example = 'z6MkrJVnaZkeFzdQyMZu1cgjg7k1pZZ6pvBQ7XJPt4swbTQ2';
    $decoded = KeyMaterial::fromMultibase($example);

    expect($decoded)->not->toBeNull()
        ->and($decoded[0])->toBe(KeyType::Ed25519)
        ->and(KeyMaterial::toMultibase($decoded[1]))->toBe($example)
        ->and(openssl_pkey_get_public($decoded[1]))->not->toBeFalse();

    [, $rsaPublic] = hmsRsaKeys();
    $rsa = KeyMaterial::fromMultibase(KeyMaterial::toMultibase($rsaPublic));

    expect($rsa[0])->toBe(KeyType::Rsa)
        ->and(KeyMaterial::rawPublicKey($rsa[1]))->toBe(KeyMaterial::rawPublicKey($rsaPublic))
        ->and(KeyMaterial::fromMultibase('zinvalid0OIl'))->toBeNull()
        ->and(KeyMaterial::fromMultibase('f00'))->toBeNull()
        ->and(KeyMaterial::fromMultibase(str_repeat('z', 9000)))->toBeNull();
});

it('accepts base58btc and base64url multikeys and keeps base58btc for classical keys', function () {
    $decoded = KeyMaterial::fromMultibase('z6MkrJVnaZkeFzdQyMZu1cgjg7k1pZZ6pvBQ7XJPt4swbTQ2');
    $raw = KeyMaterial::rawPublicKey($decoded[1]);
    $bytes = KeyMaterial::varint(KeyType::Ed25519->multicodec()).$raw;
    $unpadded = rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    $padded = strtr(base64_encode($bytes), '+/', '-_');

    expect(KeyMaterial::multibaseFor(KeyType::Ed25519))->toBe('z')
        ->and(KeyMaterial::multibaseFor(KeyType::Rsa))->toBe('z')
        ->and(KeyMaterial::multibaseFor(KeyType::EcP256))->toBe('z')
        ->and(KeyMaterial::multibaseFor(KeyType::MlDsa65))->toBe('u')
        ->and(KeyMaterial::toMultibase($decoded[1]))->toStartWith('z')
        ->and(KeyMaterial::toMultibase($decoded[1], 'u'))->toBe('u'.$unpadded);

    foreach (['u'.$unpadded, 'u'.$padded, 'U'.$padded] as $value) {
        $fromBase64 = KeyMaterial::fromMultibase($value);

        expect($fromBase64[0])->toBe(KeyType::Ed25519)
            ->and(KeyMaterial::rawPublicKey($fromBase64[1]))->toBe($raw);
    }

    expect(KeyMaterial::fromMultibase('u'.strtr($unpadded, '-_', '+/').'+'))->toBeNull()
        ->and(KeyMaterial::fromMultibase('u'.$unpadded.'A'))->toBeNull()
        ->and(KeyMaterial::fromMultibase('u'.$unpadded.'==='))->toBeNull()
        ->and(KeyMaterial::fromMultibase('u'))->toBeNull()
        ->and(KeyMaterial::fromMultibase('m'.base64_encode($bytes)))->toBeNull()
        ->and(KeyMaterial::toMultibase($decoded[1], 'f'))->toBeNull();
});

it('round trips base58', function () {
    expect(Base58::encode('hello world'))->toBe('StV1DL6CwTryKyV')
        ->and(Base58::decode('StV1DL6CwTryKyV'))->toBe('hello world')
        ->and(Base58::decode(Base58::encode("\x00\x00\xff")))->toBe("\x00\x00\xff")
        ->and(Base58::decode(Base58::encode($bytes = random_bytes(2592))))->toBe($bytes);
});

it('verifies the C2SP httpsig-pq ml-dsa-44 vector', function () {
    hmsSkipWithoutMlDsa();

    $private = hmsMlDsaSeedKey(SignatureAlgorithm::MlDsa44, 'c80d699b2daa47d54b8697f5a917c696400d7063b30a234d18ad672250ae42d9');
    $public = openssl_pkey_get_details(openssl_pkey_get_private($private))['key'];

    expect(hash('sha256', KeyMaterial::rawPublicKey($public)))->toBe('275ee838486da500342c040ef9f0cdf1e69957248e3b4d1bf05d3b1fea2a1c3c');

    $headers = [
        'host' => ['example.com'],
        'date' => ['Mon, 06 Jul 2026 20:00:00 GMT'],
        'signature-input' => ['sig1=("@method" "@target-uri" "host" "date");created=1783368000;keyid="test-key-mldsa44";alg="ml-dsa-44"'],
        'signature' => ['sig1=:'.HMS_MLDSA44_SIGNATURE.':'],
    ];

    $signature = Rfc9421::inspect($headers);
    $base = Rfc9421::signatureBase($signature->input, 'GET', 'https://example.com/foo?param=Value&Pet=dog', Rfc9421::normalizeHeaders($headers));
    $key = new VerificationKey('test-key-mldsa44', $public);
    $options = ['now' => 1783368000, 'accepted' => SignatureAlgorithm::cases()];

    expect(hash('sha256', $base))->toBe('08264481b48366f88f467c5af283f501ebb2a18ddf08dc19fa422f1f985a79e8')
        ->and(Rfc9421::verify($signature, $key, 'GET', 'https://example.com/foo?param=Value&Pet=dog', $headers, null, $options))->toBeTrue()
        ->and(SignatureAlgorithm::MlDsa44->verify($base."\n", $signature->signature, $public))->toBeFalse()
        ->and(SignatureAlgorithm::MlDsa65->verify($base, $signature->signature, $public))->toBeFalse();

    $swapped = $headers;
    $swapped['signature-input'] = [str_replace('alg="ml-dsa-44"', 'alg="ml-dsa-65"', $headers['signature-input'][0])];

    expect(Rfc9421::verify(Rfc9421::inspect($swapped), $key, 'GET', 'https://example.com/foo?param=Value&Pet=dog', $swapped, null, $options))->toBeFalse();
});

it('signs and verifies with every ML-DSA parameter set', function (SignatureAlgorithm $algorithm, string $seed, string $publicKeyHash, string $prefix) {
    hmsSkipWithoutMlDsa();

    $private = hmsMlDsaSeedKey($algorithm, $seed);
    $public = openssl_pkey_get_details(openssl_pkey_get_private($private))['key'];
    $url = 'https://remote.example/users/bob/inbox';
    $body = '{"type":"Create"}';
    $headers = ['Content-Digest' => ContentDigest::header($body)];
    $headers += Rfc9421::sign(new SigningKey('https://local.example/users/alice#'.$algorithm->keyFragment(), $private, $algorithm), 'POST', $url, $headers, ['@method', '@target-uri', 'content-digest']);
    $signature = Rfc9421::inspect($headers);

    expect(hash('sha256', KeyMaterial::rawPublicKey($public)))->toBe($publicKeyHash)
        ->and(KeyMaterial::privateKeyType($private))->toBe($algorithm->keyType())
        ->and(strlen($signature->signature))->toBe($algorithm->signatureLength())
        ->and($signature->algorithm)->toBe($algorithm->value)
        ->and(Rfc9421::verify($signature, new VerificationKey($signature->keyId, $public, $algorithm), 'POST', $url, $headers, $body))->toBeTrue()
        ->and(Rfc9421::verify($signature, new VerificationKey($signature->keyId, $public), 'POST', $url, $headers, $body.' '))->toBeFalse();

    $multibase = KeyMaterial::toMultibase($public);
    $decoded = KeyMaterial::fromMultibase($multibase);
    $fromBase58 = KeyMaterial::fromMultibase(KeyMaterial::toMultibase($public, 'z'));

    expect($multibase)->toStartWith($prefix)
        ->and($multibase)->toBe('u'.rtrim(strtr(base64_encode(KeyMaterial::varint($algorithm->keyType()->multicodec()).KeyMaterial::rawPublicKey($public)), '+/', '-_'), '='))
        ->and($decoded[0])->toBe($algorithm->keyType())
        ->and($fromBase58[0])->toBe($algorithm->keyType())
        ->and(KeyMaterial::rawPublicKey($fromBase58[1]))->toBe(KeyMaterial::rawPublicKey($public))
        ->and(Rfc9421::verify($signature, new VerificationKey($signature->keyId, $decoded[1]), 'POST', $url, $headers, $body))->toBeTrue();
})->with([
    'ml-dsa-44' => [SignatureAlgorithm::MlDsa44, 'c80d699b2daa47d54b8697f5a917c696400d7063b30a234d18ad672250ae42d9', '275ee838486da500342c040ef9f0cdf1e69957248e3b4d1bf05d3b1fea2a1c3c', 'ukC'],
    'ml-dsa-65' => [SignatureAlgorithm::MlDsa65, '40342eccce31032955f04c14256fa8cb6b6269bdc22d6ee62fd00d9338759773', '19028b7d605351042d4d3f9dcd1c1c3a93f543d1c1ce1d817db2464a81dad116', 'ukS'],
    'ml-dsa-87' => [SignatureAlgorithm::MlDsa87, '0cd2f7cc3f9772ad23031ef37aea63b3825fb46bdb5d5cc4fb620ecccc5e630b', '98a5ae2d3a88b4c07e3a6b6625789f299c31c1e4c53ca275699896258bdaa6bb', 'uki'],
]);
