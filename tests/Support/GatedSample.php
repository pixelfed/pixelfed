<?php

use App\Models\Profile;
use App\Models\Status;
use App\Services\ActorKeyService;
use App\Services\Federation\GatedFederationService;
use App\Services\Federation\GatedProofService;
use App\Services\GatedConversationService;
use App\Util\ActivityPub\Signatures\Base58;
use App\Util\ActivityPub\Signatures\KeyMaterial;

function gatedProofBob(): Profile
{
    return Profile::factory()->remote()->create([
        'domain' => 'other.example',
        'username' => '@bob@other.example',
        'remote_url' => 'https://other.example/users/bob',
    ]);
}

function gatedProofActor(): array
{
    $bob = 'https://other.example/users/bob';

    return [
        'id' => $bob,
        'type' => 'Person',
        'inbox' => $bob.'/inbox',
        'outbox' => $bob.'/outbox',
        'assertionMethod' => [[
            'id' => $bob.'#ed25519-key',
            'controller' => $bob,
            'type' => 'Multikey',
            'publicKeyMultibase' => 'z6MkthNmExpJTKidvs3PHV9Qs3NPjbZfkTF1tsGm599C2RPT',
        ]],
    ];
}

function gatedProofSample(int $revision = 1): array
{
    $context = [
        'https://www.w3.org/ns/activitystreams',
        'https://w3id.org/fep/3a95',
        'https://w3id.org/security/data-integrity/v2',
    ];
    $edited = $revision === 2;

    return [
        '@context' => $context,
        'id' => 'https://other.example/users/bob/comments/9',
        'type' => 'GatedNote',
        'attributedTo' => 'https://other.example/users/bob',
        'inReplyTo' => 'https://pixelfed.example/p/alice/1',
        'context' => 'https://pixelfed.example/p/alice/1/context',
        'to' => ['https://www.w3.org/ns/activitystreams#Public'],
        'cc' => ['https://pixelfed.example/users/alice/followers'],
        'published' => '2026-12-15T18:05:00Z',
        'content' => $edited ? '<p>Beautiful light in this one. Did you shoot this on film?</p>' : '<p>Beautiful light in this one.</p>',
        'commentRevision' => $revision,
        ...($edited ? ['updated' => '2026-12-15T18:10:00Z'] : []),
        'proof' => [
            '@context' => $context,
            'type' => 'DataIntegrityProof',
            'cryptosuite' => 'eddsa-jcs-2022',
            'verificationMethod' => 'https://other.example/users/bob#ed25519-key',
            'proofPurpose' => 'assertionMethod',
            'created' => $edited ? '2026-12-15T18:10:00Z' : '2026-12-15T18:05:00Z',
            'proofValue' => $edited
                ? 'z2f6WNeVeAFCXY9SwRmmwAGFMQr1Z8ExprUfHVhz1BvQTeaNfURJY8RiBs54LFA5hPk1fNmHy8hCe2aV34VPEKEiC'
                : 'z3DyzvAYkiGLkFUcYXwFAStwkuxiDHajSUE5CKSQmMXksExFSvTDxYAmV4KdVnA3pLFPAFJefp9KZ2j89t7SDbkdj',
        ],
    ];
}

function gatedSign(array $object, Profile $author): array
{
    $actor = $author->remote_url;
    $keyId = $actor.'#ed25519-key';
    $pair = sodium_crypto_sign_seed_keypair(hash('sha256', $keyId, true));

    ActorKeyService::syncRemote($author, [
        'id' => $actor,
        'type' => 'Person',
        'inbox' => $actor.'/inbox',
        'outbox' => $actor.'/outbox',
        'assertionMethod' => [[
            'id' => $keyId,
            'controller' => $actor,
            'type' => 'Multikey',
            'publicKeyMultibase' => KeyMaterial::BASE58BTC.Base58::encode("\xed\x01".sodium_crypto_sign_publickey($pair)),
        ]],
    ]);

    unset($object['proof']);
    $context = [...GatedFederationService::RELAY_CONTEXT, 'https://w3id.org/security/data-integrity/v2'];
    $object = ['@context' => $context, ...$object];
    $proof = [
        '@context' => $context,
        'type' => 'DataIntegrityProof',
        'cryptosuite' => 'eddsa-jcs-2022',
        'verificationMethod' => $keyId,
        'proofPurpose' => 'assertionMethod',
        'created' => now()->utc()->toIso8601ZuluString(),
    ];
    $message = (new ReflectionMethod(GatedProofService::class, 'message'))->invoke(null, $object, $proof);
    $proof['proofValue'] = KeyMaterial::BASE58BTC.Base58::encode(sodium_crypto_sign_detached($message, sodium_crypto_sign_secretkey($pair)));

    return [...$object, 'proof' => $proof];
}

function gatedLocalComment(Status $root, Profile $author, bool $admitted = true): Status
{
    $comment = Status::factory()->create([
        'profile_id' => $author->id,
        'in_reply_to_id' => $root->id,
        'in_reply_to_profile_id' => $root->profile_id,
        'scope' => GatedConversationService::SCOPE,
        'visibility' => GatedConversationService::VISIBILITY,
        'local' => true,
    ]);

    $gated = GatedConversationService::record(GatedConversationService::get($root->id), $root, $comment, GatedConversationService::ASK);

    if ($admitted && $gated->isPending()) {
        GatedConversationService::approve($gated->refresh(), $root->profile);
    }

    return $comment->fresh();
}
