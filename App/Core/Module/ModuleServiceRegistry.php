<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Module;

final class ModuleServiceRegistry
{
    /** @var array<string, array<string, object>> */
    private array $services = [];

    public function register(string $owner, string $name, object $service): void
    {
        ModuleId::assertExternal($owner);
        self::assertName($name);

        if (isset($this->services[$owner][$name])) {
            throw new \LogicException(sprintf('Duplicate module service %s:%s.', $owner, $name));
        }

        $this->services[$owner][$name] = $service;
    }

    public function get(string $owner, string $name): ?object
    {
        ModuleId::assertExternal($owner);
        self::assertName($name);
        return $this->services[$owner][$name] ?? null;
    }

    public function removeOwner(string $owner): void
    {
        ModuleId::assertExternal($owner);
        unset($this->services[$owner]);
    }

    private static function assertName(string $name): void
    {
        if (preg_match('/^[A-Za-z][A-Za-z0-9._-]{0,63}$/', $name) !== 1) {
            throw new \InvalidArgumentException('Invalid module service name: ' . $name);
        }
    }
}
