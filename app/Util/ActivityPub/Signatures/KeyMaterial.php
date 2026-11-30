<?php

namespace App\Util\ActivityPub\Signatures;

use OpenSSLAsymmetricKey;
use Throwable;

final class KeyMaterial
{
    public const int MAX_MULTIBASE_LENGTH = 8192;

    public const string BASE58BTC = 'z';

    public const string BASE64URL = 'u';

    public const string BASE64URL_PAD = 'U';

    public static function pem(string $pem): ?array
    {
        if (! preg_match('/-----BEGIN ([A-Z0-9 ]+)-----(.+?)-----END \1-----/s', $pem, $match)) {
            return null;
        }

        $der = base64_decode((string) preg_replace('/\s+/', '', $match[2]), true);

        if ($der === false || $der === '') {
            return null;
        }

        return [$match[1], $der];
    }

    public static function publicKeyType(OpenSSLAsymmetricKey|string|null $key): ?KeyType
    {
        $pem = self::publicPem($key);

        if ($pem === null) {
            return null;
        }

        $decoded = self::pem($pem);

        if ($decoded === null) {
            return null;
        }

        [$label, $der] = $decoded;

        if ($label === 'RSA PUBLIC KEY') {
            return KeyType::Rsa;
        }

        if ($label !== 'PUBLIC KEY') {
            return null;
        }

        try {
            return self::spkiType($der);
        } catch (Throwable) {
            return null;
        }
    }

    public static function privateKeyType(OpenSSLAsymmetricKey|string|null $key): ?KeyType
    {
        if ($key instanceof OpenSSLAsymmetricKey) {
            $details = openssl_pkey_get_details($key);

            return is_array($details) ? self::publicKeyType($details['key'] ?? null) : null;
        }

        if (! is_string($key) || $key === '') {
            return null;
        }

        $decoded = self::pem($key);

        if ($decoded === null) {
            return null;
        }

        [$label, $der] = $decoded;

        try {
            return match ($label) {
                'RSA PRIVATE KEY' => KeyType::Rsa,
                'EC PRIVATE KEY' => self::ecPrivateKeyType($der),
                'PRIVATE KEY' => self::pkcs8Type($der),
                default => null,
            };
        } catch (Throwable) {
            return null;
        }
    }

    public static function publicPem(OpenSSLAsymmetricKey|string|null $key): ?string
    {
        if ($key instanceof OpenSSLAsymmetricKey) {
            $details = openssl_pkey_get_details($key);

            return is_array($details) && is_string($details['key'] ?? null) ? $details['key'] : null;
        }

        return is_string($key) && $key !== '' ? $key : null;
    }

    public static function rawPublicKey(string $pem): ?string
    {
        $decoded = self::pem($pem);

        if ($decoded === null) {
            return null;
        }

        [$label, $der] = $decoded;

        if ($label === 'RSA PUBLIC KEY') {
            return $der;
        }

        if ($label !== 'PUBLIC KEY') {
            return null;
        }

        try {
            [$type, $bits] = self::spki($der);
        } catch (Throwable) {
            return null;
        }

        if ($type === null) {
            return null;
        }

        if ($type->isEc()) {
            return self::compressPoint($bits);
        }

        return $bits;
    }

    public static function spkiPem(KeyType $type, string $raw): string
    {
        $der = Der::sequence($type->algorithmIdentifier().Der::bitString($raw));

        return "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END PUBLIC KEY-----\n";
    }

    public static function toMultibase(string $publicPem, ?string $base = null): ?string
    {
        $type = self::publicKeyType($publicPem);
        $raw = self::rawPublicKey($publicPem);

        if ($type === null || $raw === null) {
            return null;
        }

        $expected = $type->rawPublicKeyLength();

        if ($expected !== null && strlen($raw) !== $expected) {
            return null;
        }

        $bytes = self::varint($type->multicodec()).$raw;

        return match ($base ?? self::multibaseFor($type)) {
            self::BASE64URL => self::BASE64URL.rtrim(strtr(base64_encode($bytes), '+/', '-_'), '='),
            self::BASE58BTC => self::BASE58BTC.Base58::encode($bytes),
            default => null,
        };
    }

    public static function multibaseFor(KeyType $type): string
    {
        return $type->isMlDsa() ? self::BASE64URL : self::BASE58BTC;
    }

    public static function fromMultibase(mixed $multibase): ?array
    {
        if (
            ! is_string($multibase)
            || strlen($multibase) < 2
            || strlen($multibase) > self::MAX_MULTIBASE_LENGTH
        ) {
            return null;
        }

        $bytes = self::decodeMultibase($multibase);

        if ($bytes === null) {
            return null;
        }

        $offset = 0;
        $code = self::readVarint($bytes, $offset);

        if ($code === null) {
            return null;
        }

        $type = KeyType::fromMulticodec($code);

        if ($type === null) {
            return null;
        }

        $raw = substr($bytes, $offset);
        $expected = $type->rawPublicKeyLength();

        if ($raw === '' || ($expected !== null && strlen($raw) !== $expected)) {
            return null;
        }

        if ($type->isEc() && ! in_array($raw[0], ["\x02", "\x03"], true)) {
            return null;
        }

        if ($type === KeyType::Rsa) {
            try {
                [$tag] = Der::single($raw);
            } catch (Throwable) {
                return null;
            }

            if ($tag !== Der::SEQUENCE) {
                return null;
            }
        }

        return [$type, self::spkiPem($type, $raw)];
    }

    public static function decodeMultibase(string $multibase): ?string
    {
        $payload = substr($multibase, 1);

        if ($payload === '') {
            return null;
        }

        return match ($multibase[0]) {
            self::BASE58BTC => self::decodeBase58($payload),
            self::BASE64URL, self::BASE64URL_PAD => self::decodeBase64Url($payload),
            default => null,
        };
    }

    public static function varint(int $value): string
    {
        $out = '';

        do {
            $byte = $value & 0x7F;
            $value >>= 7;

            if ($value > 0) {
                $byte |= 0x80;
            }

            $out .= chr($byte);
        } while ($value > 0);

        return $out;
    }

    public static function readVarint(string $bytes, int &$offset): ?int
    {
        $value = 0;
        $shift = 0;
        $size = strlen($bytes);

        while ($offset < $size && $shift <= 28) {
            $byte = ord($bytes[$offset++]);
            $value |= ($byte & 0x7F) << $shift;

            if (($byte & 0x80) === 0) {
                return $value;
            }

            $shift += 7;
        }

        return null;
    }

    private static function decodeBase58(string $payload): ?string
    {
        try {
            return Base58::decode($payload);
        } catch (Throwable) {
            return null;
        }
    }

    private static function decodeBase64Url(string $payload): ?string
    {
        if (! preg_match('/^[A-Za-z0-9_-]+={0,2}$/', $payload)) {
            return null;
        }

        $payload = rtrim($payload, '=');

        if (strlen($payload) % 4 === 1) {
            return null;
        }

        $decoded = base64_decode(str_pad(strtr($payload, '-_', '+/'), (int) ceil(strlen($payload) / 4) * 4, '='), true);

        return $decoded === false || $decoded === '' ? null : $decoded;
    }

    private static function spkiType(string $der): ?KeyType
    {
        return self::spki($der)[0];
    }

    private static function spki(string $der): array
    {
        [$tag, $value] = Der::single($der);

        if ($tag !== Der::SEQUENCE) {
            return [null, ''];
        }

        $children = Der::children($value);

        if (count($children) !== 2 || $children[0][0] !== Der::SEQUENCE || $children[1][0] !== Der::BIT_STRING) {
            return [null, ''];
        }

        $type = self::algorithmType($children[0][1]);
        $bits = $children[1][1];

        if ($bits === '' || $bits[0] !== "\x00") {
            return [null, ''];
        }

        return [$type, substr($bits, 1)];
    }

    private static function pkcs8Type(string $der): ?KeyType
    {
        [$tag, $value] = Der::single($der);

        if ($tag !== Der::SEQUENCE) {
            return null;
        }

        $children = Der::children($value);

        if (count($children) < 3 || $children[0][0] !== Der::INTEGER || $children[1][0] !== Der::SEQUENCE) {
            return null;
        }

        return self::algorithmType($children[1][1]);
    }

    private static function ecPrivateKeyType(string $der): ?KeyType
    {
        [$tag, $value] = Der::single($der);

        if ($tag !== Der::SEQUENCE) {
            return null;
        }

        foreach (Der::children($value) as [$childTag, $childValue]) {
            if ($childTag === 0xA0) {
                [$oidTag, $oid] = Der::single($childValue);

                if ($oidTag === Der::OID) {
                    return KeyType::fromOid(KeyType::OID_EC, bin2hex($oid));
                }
            }
        }

        return null;
    }

    private static function algorithmType(string $algorithmIdentifier): ?KeyType
    {
        $parts = Der::children($algorithmIdentifier);

        if ($parts === [] || $parts[0][0] !== Der::OID) {
            return null;
        }

        $parameter = null;

        if (isset($parts[1]) && $parts[1][0] === Der::OID) {
            $parameter = bin2hex($parts[1][1]);
        }

        return KeyType::fromOid(bin2hex($parts[0][1]), $parameter);
    }

    private static function compressPoint(string $point): ?string
    {
        if ($point === '') {
            return null;
        }

        if ($point[0] === "\x02" || $point[0] === "\x03") {
            return $point;
        }

        if ($point[0] !== "\x04" || strlen($point) % 2 !== 1) {
            return null;
        }

        $size = intdiv(strlen($point) - 1, 2);
        $x = substr($point, 1, $size);
        $y = substr($point, 1 + $size, $size);

        return ((ord($y[$size - 1]) & 1) ? "\x03" : "\x02").$x;
    }
}
