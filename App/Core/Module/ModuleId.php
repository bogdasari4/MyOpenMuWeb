<?php

declare(strict_types=1);

namespace App\Core\Module;

final class ModuleId
{
    public static function assert(string $id): void
    {
        if (preg_match('/^[a-z][a-z0-9]*(?:[.-][a-z0-9]+)*$/', $id) !== 1) {
            throw new \InvalidArgumentException('Invalid module id: ' . $id);
        }
    }

    public static function assertExternal(string $id): void
    {
        self::assert($id);
        if ($id === 'core' || str_starts_with($id, 'core.') || str_starts_with($id, 'core-')) {
            throw new \InvalidArgumentException('Module id uses a Core-reserved namespace: ' . $id);
        }
    }
}
