<?php

namespace App\Util\ActivityPub\Signatures;

enum KeyType: string
{
    case Rsa = 'rsa';
    case EcP256 = 'p-256';
    case EcP384 = 'p-384';
    case Ed25519 = 'ed25519';
    case MlDsa44 = 'ml-dsa-44';
    case MlDsa65 = 'ml-dsa-65';
    case MlDsa87 = 'ml-dsa-87';

    public const string OID_RSA = '2a864886f70d010101';

    public const string OID_RSA_PSS = '2a864886f70d01010a';

    public const string OID_EC = '2a8648ce3d0201';

    public const string OID_P256 = '2a8648ce3d030107';

    public const string OID_P384 = '2b81040022';

    public const string OID_ED25519 = '2b6570';

    public const string OID_ML_DSA_44 = '608648016503040311';

    public const string OID_ML_DSA_65 = '608648016503040312';

    public const string OID_ML_DSA_87 = '608648016503040313';

    public function multicodec(): int
    {
        return match ($this) {
            self::Rsa => 0x1205,
            self::EcP256 => 0x1200,
            self::EcP384 => 0x1201,
            self::Ed25519 => 0xED,
            self::MlDsa44 => 0x1210,
            self::MlDsa65 => 0x1211,
            self::MlDsa87 => 0x1212,
        };
    }

    public static function fromMulticodec(int $code): ?self
    {
        foreach (self::cases() as $case) {
            if ($case->multicodec() === $code) {
                return $case;
            }
        }

        return null;
    }

    public function rawPublicKeyLength(): ?int
    {
        return match ($this) {
            self::Ed25519 => 32,
            self::EcP256 => 33,
            self::EcP384 => 49,
            self::MlDsa44 => 1312,
            self::MlDsa65 => 1952,
            self::MlDsa87 => 2592,
            self::Rsa => null,
        };
    }

    public function isMlDsa(): bool
    {
        return in_array($this, [self::MlDsa44, self::MlDsa65, self::MlDsa87], true);
    }

    public function isEc(): bool
    {
        return $this === self::EcP256 || $this === self::EcP384;
    }

    public function opensslName(): ?string
    {
        return match ($this) {
            self::Ed25519 => 'ED25519',
            self::MlDsa44 => 'ML-DSA-44',
            self::MlDsa65 => 'ML-DSA-65',
            self::MlDsa87 => 'ML-DSA-87',
            default => null,
        };
    }

    public static function fromOid(string $algorithmOid, ?string $parameterOid = null): ?self
    {
        return match ($algorithmOid) {
            self::OID_RSA, self::OID_RSA_PSS => self::Rsa,
            self::OID_ED25519 => self::Ed25519,
            self::OID_ML_DSA_44 => self::MlDsa44,
            self::OID_ML_DSA_65 => self::MlDsa65,
            self::OID_ML_DSA_87 => self::MlDsa87,
            self::OID_EC => match ($parameterOid) {
                self::OID_P256 => self::EcP256,
                self::OID_P384 => self::EcP384,
                default => null,
            },
            default => null,
        };
    }

    public function algorithmIdentifier(): string
    {
        return match ($this) {
            self::Rsa => Der::sequence(Der::oid(self::OID_RSA).Der::null()),
            self::EcP256 => Der::sequence(Der::oid(self::OID_EC).Der::oid(self::OID_P256)),
            self::EcP384 => Der::sequence(Der::oid(self::OID_EC).Der::oid(self::OID_P384)),
            self::Ed25519 => Der::sequence(Der::oid(self::OID_ED25519)),
            self::MlDsa44 => Der::sequence(Der::oid(self::OID_ML_DSA_44)),
            self::MlDsa65 => Der::sequence(Der::oid(self::OID_ML_DSA_65)),
            self::MlDsa87 => Der::sequence(Der::oid(self::OID_ML_DSA_87)),
        };
    }
}
