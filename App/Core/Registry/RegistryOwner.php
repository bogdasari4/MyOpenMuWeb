<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Registry;

use App\Core\Module\ModuleId;

final class RegistryOwner
{
    public static function assert(string $owner): void
    {
        ModuleId::assert($owner);
    }
}
