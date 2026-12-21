<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Module;

final readonly class Sha256PackageVerifier implements ModulePackageTrustVerifier
{
    private string $expectedHash;

    public function __construct(string $expectedHash)
    {
        $normalized = strtolower(trim($expectedHash));
        if (preg_match('/^[a-f0-9]{64}$/', $normalized) !== 1) {
            throw new \InvalidArgumentException('Expected module package SHA-256 must contain exactly 64 hexadecimal characters.');
        }
        $this->expectedHash = $normalized;
    }

    public function verify(string $packageFile): void
    {
        $actual = hash_file('sha256', $packageFile);
        if ($actual === false) {
            throw new \RuntimeException('Unable to calculate module package SHA-256.');
        }
        if (!hash_equals($this->expectedHash, strtolower($actual))) {
            throw new \RuntimeException('Module package SHA-256 does not match the expected value.');
        }
    }
}
