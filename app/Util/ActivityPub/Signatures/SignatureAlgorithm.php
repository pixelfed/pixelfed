<?php

namespace App\Util\ActivityPub\Signatures;

use OpenSSLAsymmetricKey;
use phpseclib4\Crypt\PublicKeyLoader;
use Throwable;

enum SignatureAlgorithm: string
{
    case RsaV15Sha256 = 'rsa-v1_5-sha256';
    case RsaPssSha512 = 'rsa-pss-sha512';
    case EcdsaP256Sha256 = 'ecdsa-p256-sha256';
    case EcdsaP384Sha384 = 'ecdsa-p384-sha384';
    case Ed25519 = 'ed25519';
    case MlDsa44 = 'ml-dsa-44';
    case MlDsa65 = 'ml-dsa-65';
    case MlDsa87 = 'ml-dsa-87';

    public static function fromConfig(mixed $value, self $default = self::RsaV15Sha256): self
    {
        if ($value instanceof self) {
            return $value;
        }

        if (! is_string($value)) {
            return $default;
        }

        $value = strtolower(trim($value));

        return self::tryFrom($value) ?? match ($value) {
            'rsa-sha256', 'rsa', 'rsa-sha-256' => self::RsaV15Sha256,
            'mldsa44', 'ml-dsa44' => self::MlDsa44,
            'mldsa65', 'ml-dsa65' => self::MlDsa65,
            'mldsa87', 'ml-dsa87' => self::MlDsa87,
            default => $default,
        };
    }

    public static function defaultFor(KeyType $type): self
    {
        return match ($type) {
            KeyType::Rsa => self::RsaV15Sha256,
            KeyType::EcP256 => self::EcdsaP256Sha256,
            KeyType::EcP384 => self::EcdsaP384Sha384,
            KeyType::Ed25519 => self::Ed25519,
            KeyType::MlDsa44 => self::MlDsa44,
            KeyType::MlDsa65 => self::MlDsa65,
            KeyType::MlDsa87 => self::MlDsa87,
        };
    }

    public function keyType(): KeyType
    {
        return match ($this) {
            self::RsaV15Sha256, self::RsaPssSha512 => KeyType::Rsa,
            self::EcdsaP256Sha256 => KeyType::EcP256,
            self::EcdsaP384Sha384 => KeyType::EcP384,
            self::Ed25519 => KeyType::Ed25519,
            self::MlDsa44 => KeyType::MlDsa44,
            self::MlDsa65 => KeyType::MlDsa65,
            self::MlDsa87 => KeyType::MlDsa87,
        };
    }

    public function usesMainKey(): bool
    {
        return $this->keyType() === KeyType::Rsa;
    }

    public function isGeneratable(): bool
    {
        return $this === self::Ed25519 || $this->isPostQuantum();
    }

    public function isPostQuantum(): bool
    {
        return $this->keyType()->isMlDsa();
    }

    public function keyFragment(): string
    {
        return $this->value.'-key';
    }

    public function signatureLength(): ?int
    {
        return match ($this) {
            self::EcdsaP256Sha256, self::Ed25519 => 64,
            self::EcdsaP384Sha384 => 96,
            self::MlDsa44 => 2420,
            self::MlDsa65 => 3309,
            self::MlDsa87 => 4627,
            default => null,
        };
    }

    public function isSupported(): bool
    {
        return match ($this) {
            self::RsaV15Sha256, self::EcdsaP256Sha256, self::EcdsaP384Sha384 => true,
            self::RsaPssSha512 => class_exists(PublicKeyLoader::class),
            self::Ed25519 => OPENSSL_VERSION_NUMBER >= 0x30000000,
            self::MlDsa44, self::MlDsa65, self::MlDsa87 => OPENSSL_VERSION_NUMBER >= 0x30500000,
        };
    }

    public static function supported(): array
    {
        return array_values(array_filter(self::cases(), fn (self $algorithm) => $algorithm->isSupported()));
    }

    public function sign(string $message, OpenSSLAsymmetricKey|string $privateKey): string
    {
        if (! $this->isSupported()) {
            throw new SignatureException("Signature algorithm {$this->value} is not supported by this server.");
        }

        if (KeyMaterial::privateKeyType($privateKey) !== $this->keyType()) {
            throw new SignatureException("Private key does not match signature algorithm {$this->value}.");
        }

        if ($this === self::RsaPssSha512) {
            return $this->pss()->sign($message, $privateKey);
        }

        $key = $privateKey instanceof OpenSSLAsymmetricKey ? $privateKey : openssl_pkey_get_private($privateKey);

        if ($key === false) {
            throw new SignatureException('Unable to load the private signing key.');
        }

        $signature = '';

        if (! openssl_sign($message, $signature, $key, $this->opensslDigest()) || ! is_string($signature) || $signature === '') {
            throw new SignatureException("Unable to create a {$this->value} signature.");
        }

        if ($this === self::EcdsaP256Sha256 || $this === self::EcdsaP384Sha384) {
            $signature = self::ecdsaDerToRaw($signature, intdiv((int) $this->signatureLength(), 2));
        }

        return $signature;
    }

    public function verify(string $message, string $signature, OpenSSLAsymmetricKey|string $publicKey): bool
    {
        if (! $this->isSupported() || $signature === '') {
            return false;
        }

        if (KeyMaterial::publicKeyType($publicKey) !== $this->keyType()) {
            return false;
        }

        $length = $this->signatureLength();

        if ($length !== null && strlen($signature) !== $length) {
            return false;
        }

        try {
            if ($this === self::RsaPssSha512) {
                return $this->pss()->verify($message, $signature, $publicKey);
            }

            if ($this === self::EcdsaP256Sha256 || $this === self::EcdsaP384Sha384) {
                $signature = self::ecdsaRawToDer($signature);
            }

            $key = $publicKey instanceof OpenSSLAsymmetricKey ? $publicKey : openssl_pkey_get_public($publicKey);

            if ($key === false) {
                return false;
            }

            return openssl_verify($message, $signature, $key, $this->opensslDigest()) === 1;
        } catch (Throwable) {
            return false;
        }
    }

    private function opensslDigest(): int
    {
        return match ($this) {
            self::RsaV15Sha256, self::EcdsaP256Sha256 => OPENSSL_ALGO_SHA256,
            self::EcdsaP384Sha384 => OPENSSL_ALGO_SHA384,
            self::RsaPssSha512 => OPENSSL_ALGO_SHA512,
            self::Ed25519, self::MlDsa44, self::MlDsa65, self::MlDsa87 => 0,
        };
    }

    private function pss(): RsaPss
    {
        return new RsaPss;
    }

    private static function ecdsaDerToRaw(string $der, int $size): string
    {
        [$tag, $value] = Der::single($der);
        $parts = Der::children($value);

        if ($tag !== Der::SEQUENCE || count($parts) !== 2 || $parts[0][0] !== Der::INTEGER || $parts[1][0] !== Der::INTEGER) {
            throw new SignatureException('Invalid ECDSA signature encoding.');
        }

        $out = '';

        foreach ($parts as [, $integer]) {
            $integer = ltrim($integer, "\x00");

            if (strlen($integer) > $size) {
                throw new SignatureException('Invalid ECDSA signature length.');
            }

            $out .= str_pad($integer, $size, "\x00", STR_PAD_LEFT);
        }

        return $out;
    }

    private static function ecdsaRawToDer(string $raw): string
    {
        $size = intdiv(strlen($raw), 2);

        return Der::sequence(Der::integer(substr($raw, 0, $size)).Der::integer(substr($raw, $size)));
    }
}
