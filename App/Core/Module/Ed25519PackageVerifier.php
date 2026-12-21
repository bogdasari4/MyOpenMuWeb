<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Module;

final readonly class Ed25519PackageVerifier implements ModulePackageTrustVerifier
{
    private string $publicKey;
    private string $signature;

    public function __construct(string $publicKeyBase64, string $signatureBase64)
    {
        if (!defined('SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES') || !defined('SODIUM_CRYPTO_SIGN_BYTES')) {
            throw new \RuntimeException('Ed25519 module verification requires the sodium extension.');
        }

        $publicKey = base64_decode(trim($publicKeyBase64), true);
        $signature = base64_decode(trim($signatureBase64), true);
        if ($publicKey === false || strlen($publicKey) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            throw new \InvalidArgumentException('Invalid Ed25519 module publisher public key.');
        }
        if ($signature === false || strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES) {
            throw new \InvalidArgumentException('Invalid Ed25519 module package signature.');
        }

        $this->publicKey = $publicKey;
        $this->signature = $signature;
    }

    public function verify(string $packageFile): void
    {
        if (!function_exists('sodium_crypto_sign_verify_detached')) {
            throw new \RuntimeException('Ed25519 module verification requires the sodium extension.');
        }
        $contents = @file_get_contents($packageFile);
        if ($contents === false) {
            throw new \RuntimeException('Unable to read module package for Ed25519 verification.');
        }
        if (!sodium_crypto_sign_verify_detached($this->signature, $contents, $this->publicKey)) {
            throw new \RuntimeException('Module package Ed25519 signature is not trusted.');
        }
    }
}
