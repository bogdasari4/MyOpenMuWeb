<?php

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
