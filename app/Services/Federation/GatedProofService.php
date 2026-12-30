<?php

namespace App\Services\Federation;

use App\Federation\Validators\ReplyRequestValidator;
use App\Models\ActorKey;
use App\Models\Profile;
use App\Services\ActivityPubFetchService;
use App\Services\ActorKeyService;
use App\Services\GatedConversationService;
use App\Util\ActivityPub\Helpers;
use App\Util\ActivityPub\Signatures\Base58;
use App\Util\ActivityPub\Signatures\KeyMaterial;
use App\Util\ActivityPub\Signatures\KeyType;
use App\Util\ActivityPub\Signatures\SignatureAlgorithm;
use App\Util\ActivityPub\Signatures\SignatureException;
use App\Util\ActivityPub\Signatures\SignatureFormat;
use DateTimeImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Throwable;

final class GatedProofService
{
    private const string DATA_INTEGRITY = 'https://w3id.org/security/data-integrity/v2';

    private const string GATED_CONTEXT = 'https://w3id.org/fep/3a95';

    private const string SUITE = 'eddsa-jcs-2022';

    private const int MAX_INTEGER = 9007199254740991;

    public static function sign(array $object, Profile $profile): array
    {
        if ($profile->domain !== null || ! self::ownedBy($object, $profile) || array_key_exists('proof', $object)) {
            throw new SignatureException('Expected an unsigned local gated comment or interaction owned by the signer.');
        }

        if (($object['attachment'] ?? null) instanceof Collection) {
            $object['attachment'] = $object['attachment']->values()->all();
        }

        $context = $object['@context'] ?? [];
        $context = is_array($context) && array_is_list($context) ? $context : [$context];

        if (! in_array(GatedFederationService::AS_CONTEXT, $context, true)) {
            array_unshift($context, GatedFederationService::AS_CONTEXT);
        }

        if ($object['type'] === GatedConversationService::OBJECT_TYPE && ! in_array(self::GATED_CONTEXT, $context, true)) {
            $context[] = self::GATED_CONTEXT;
        }

        if (! in_array(self::DATA_INTEGRITY, $context, true)) {
            $context[] = self::DATA_INTEGRITY;
        }

        $object['@context'] = $context;
        $key = ActorKeyService::signingKey($profile, SignatureFormat::Rfc9421, SignatureAlgorithm::Ed25519);

        if ($key?->algorithm !== SignatureAlgorithm::Ed25519 || ! self::keyBelongsTo($key->keyId, $profile)) {
            throw new SignatureException('An active Ed25519 assertion key is required for gated conversations.');
        }

        $proof = [
            '@context' => $context,
            'type' => 'DataIntegrityProof',
            'cryptosuite' => self::SUITE,
            'verificationMethod' => $key->keyId,
            'proofPurpose' => 'assertionMethod',
            'created' => now()->utc()->toIso8601ZuluString(),
        ];

        $proof['proofValue'] = KeyMaterial::BASE58BTC.Base58::encode($key->sign(self::message($object, $proof)));
        $object['proof'] = $proof;

        return $object;
    }

    public static function verify(array $object, Profile $profile): bool
    {
        try {
            $proof = $object['proof'] ?? null;
            $context = $object['@context'] ?? null;

            if (! self::ownedBy($object, $profile)
                || ! is_array($proof) || ! is_array($context) || $context === []
                || ($proof['type'] ?? null) !== 'DataIntegrityProof'
                || ($proof['cryptosuite'] ?? null) !== self::SUITE
                || ($proof['proofPurpose'] ?? null) !== 'assertionMethod'
                || ! self::keyBelongsTo($proof['verificationMethod'] ?? null, $profile)
                || self::canonical($context) !== self::canonical($proof['@context'] ?? null)
                || ! self::validDates($proof)) {
                return false;
            }

            $value = $proof['proofValue'] ?? null;

            if (! is_string($value) || strlen($value) > 89 || ! str_starts_with($value, KeyMaterial::BASE58BTC)) {
                return false;
            }

            $signature = KeyMaterial::decodeMultibase($value);

            if ($signature === null || strlen($signature) !== SignatureAlgorithm::Ed25519->signatureLength()) {
                return false;
            }

            unset($object['proof'], $proof['proofValue']);
            $message = self::message($object, $proof);
            $key = self::assertionKey($profile, $proof['verificationMethod']);

            return $key !== null && SignatureAlgorithm::Ed25519->verify($message, $signature, $key);
        } catch (Throwable) {
            return false;
        }
    }

    private static function ownedBy(array $object, Profile $profile): bool
    {
        $owner = match ($object['type'] ?? null) {
            GatedConversationService::OBJECT_TYPE => $object['attributedTo'] ?? null,
            'Like', 'Undo' => $object['actor'] ?? null,
            default => null,
        };

        return $profile->id !== null && $profile->status === null
            && is_string($owner) && $owner === $profile->permalink()
            && ($object['actor'] ?? $owner) === $owner
            && ($object['attributedTo'] ?? $owner) === $owner
            && is_string($object['id'] ?? null)
            && ReplyRequestValidator::sameOrigin($object['id'], $owner);
    }

    private static function keyBelongsTo(mixed $id, Profile $profile): bool
    {
        return is_string($id) && strlen($id) <= 255
            && str_starts_with($id, $profile->permalink().'#')
            && substr_count($id, '#') === 1 && ! str_ends_with($id, '#');
    }

    private static function assertionKey(Profile $profile, string $keyId): ?string
    {
        $query = ActorKey::query()->where('profile_id', $profile->id)->where('key_id', $keyId);
        $key = $query->first();

        if (! $key && $profile->domain !== null && $profile->remote_url
            && ! Helpers::isLocalDomain(parse_url($profile->remote_url, PHP_URL_HOST))
            && Cache::add('pf:gated:assertion-refresh:'.$profile->id, 1, 60)) {
            $actor = ActivityPubFetchService::fetchRequest($profile->remote_url, true, direct: true);

            if (is_array($actor) && ($actor['id'] ?? null) === $profile->remote_url
                && Helpers::isValidProfileData($actor, $profile->remote_url)
                && in_array($keyId, array_column(ActorKeyService::remoteMultikeys($actor), 'key_id'), true)) {
                ActorKeyService::syncRemote($profile, $actor);
                $key = $query->first();
            }
        }

        if (! $key || $key->key_id !== $keyId || ! $key->isActive()
            || $key->isLocal() !== ($profile->domain === null)
            || $key->signatureAlgorithm() !== SignatureAlgorithm::Ed25519) {
            return null;
        }

        $decoded = KeyMaterial::fromMultibase($key->public_key_multibase);

        return $decoded && $decoded[0] === KeyType::Ed25519 && $decoded[1] === $key->public_key
            ? $decoded[1]
            : null;
    }

    private static function validDates(array $proof): bool
    {
        return (! array_key_exists('created', $proof) || ReplyRequestValidator::timestamp($proof['created']))
            && (! array_key_exists('expires', $proof)
                || (ReplyRequestValidator::timestamp($proof['expires']) && new DateTimeImmutable($proof['expires']) > now()));
    }

    private static function message(array $object, array $proof): string
    {
        return hash('sha256', self::canonical($proof), true).hash('sha256', self::canonical($object), true);
    }

    private static function canonical(mixed $value): string
    {
        return json_encode(self::ordered($value, 0), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_LINE_TERMINATORS);
    }

    private static function ordered(mixed $value, int $depth): mixed
    {
        if ($depth > 32) {
            throw new SignatureException('Gated object exceeds the supported JSON depth.');
        }

        if (is_array($value)) {
            if (! array_is_list($value)) {
                $names = [];

                foreach ($value as $key => $_) {
                    if (! is_string($key)) {
                        throw new SignatureException('Ambiguous JSON object key.');
                    }

                    $names[$key] = mb_convert_encoding($key, 'UTF-16BE', 'UTF-8');
                }

                uksort($value, static fn ($a, $b) => strcmp($names[$a], $names[$b]));
            }

            foreach ($value as $key => $child) {
                $value[$key] = self::ordered($child, $depth + 1);
            }

            return $value;
        }

        if (is_null($value) || is_bool($value) || is_string($value)) {
            return $value;
        }

        if (is_int($value) && abs($value) <= self::MAX_INTEGER) {
            return $value;
        }

        if (is_float($value) && is_finite($value) && abs($value) <= self::MAX_INTEGER
            && ini_get('serialize_precision') === '-1' && ($value == 0.0 || abs($value) >= 0.0001)) {
            return $value == 0.0 ? 0 : $value;
        }

        throw new SignatureException('Unsupported or lossy JSON value in a gated proof.');
    }
}
