<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Module;

final readonly class ModuleFactory
{
    public function __construct(private ModuleAutoloader $autoloader)
    {
    }

    public function create(ModuleManifest $manifest): ModuleInterface
    {
        $this->autoloader->add($manifest);
        $class = $manifest->entryClass;

        if (!class_exists($class)) {
            throw new \RuntimeException('Module entry class cannot be autoloaded: ' . $class);
        }

        $reflection = new \ReflectionClass($class);
        if (!$reflection->isInstantiable()) {
            throw new \RuntimeException('Module entry class is not instantiable: ' . $class);
        }
        $constructor = $reflection->getConstructor();
        if ($constructor !== null && $constructor->getNumberOfRequiredParameters() > 0) {
            throw new \RuntimeException('Module entry constructor must not require arguments: ' . $class);
        }

        $module = $reflection->newInstance();
        if (!$module instanceof ModuleInterface) {
            throw new \RuntimeException('Module entry class must implement ModuleInterface: ' . $class);
        }
        if ($module->id() !== $manifest->id) {
            throw new \RuntimeException('Module entry id does not match manifest id: ' . $manifest->id);
        }
        $coreApiVersion = $module->coreApiVersion();
        if ($coreApiVersion !== $manifest->coreApi || $coreApiVersion !== ModuleRuntime::CORE_MODULE_API) {
            throw new \RuntimeException('Module entry CORE_MODULE_API does not match the installed manifest/core: ' . $manifest->id);
        }

        return $module;
    }

    public function release(string $id): void
    {
        $this->autoloader->remove($id);
    }
}
