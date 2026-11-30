<?php

namespace App\Util\ActivityPub\Signatures;

use OpenSSLAsymmetricKey;
use phpseclib4\Crypt\PublicKeyLoader;
use phpseclib4\Crypt\RSA;
use phpseclib4\Crypt\RSA\PrivateKey;
use phpseclib4\Crypt\RSA\PublicKey;

final class RsaPss
{
    public function sign(string $message, OpenSSLAsymmetricKey|string $privateKey): string
    {
        if ($privateKey instanceof OpenSSLAsymmetricKey) {
            $exported = '';

            if (! openssl_pkey_export($privateKey, $exported) || ! is_string($exported)) {
                throw new SignatureException('Unable to export the private signing key.');
            }

            $privateKey = $exported;
        }

        $key = PublicKeyLoader::loadPrivateKey($privateKey);

        if (! $key instanceof PrivateKey) {
            throw new SignatureException('rsa-pss-sha512 requires an RSA private key.');
        }

        $signature = $this->configure($key)->sign($message);

        if (! is_string($signature) || $signature === '') {
            throw new SignatureException('Unable to create an rsa-pss-sha512 signature.');
        }

        return $signature;
    }

    public function verify(string $message, string $signature, OpenSSLAsymmetricKey|string $publicKey): bool
    {
        $pem = KeyMaterial::publicPem($publicKey);

        if ($pem === null) {
            return false;
        }

        $key = PublicKeyLoader::loadPublicKey($pem);

        if (! $key instanceof PublicKey) {
            return false;
        }

        return $this->configure($key)->verify($message, $signature);
    }

    private function configure(PrivateKey|PublicKey $key): PrivateKey|PublicKey
    {
        return $key
            ->withPadding(RSA::SIGNATURE_PSS)
            ->withHash('sha512')
            ->withMGFHash('sha512')
            ->withSaltLength(64);
    }
}
