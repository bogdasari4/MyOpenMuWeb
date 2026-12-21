<?php

declare(strict_types=1);

namespace App\Core\Module;

interface ModulePackageTrustVerifier
{
    public function verify(string $packageFile): void;
}
