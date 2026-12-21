<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Module;

final class ModuleUninstallPolicy
{
    public const PRESERVE_DATA = 'preserve-data';
    public const PURGE_DATA = 'purge-data';

    public static function assert(string $policy): void
    {
        if (!in_array($policy, [self::PRESERVE_DATA, self::PURGE_DATA], true)) {
            throw new \InvalidArgumentException('Invalid module uninstall data policy: ' . $policy);
        }
    }
}
