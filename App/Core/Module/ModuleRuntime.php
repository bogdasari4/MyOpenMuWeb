<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Module;

use App\Core\ApplicationContext;

final class ModuleRuntime
{
    public const CORE_MODULE_API = 3;

    /** @var array<string, array{module:ModuleInterface,extensions:ModuleExtensions}> */
    private array $registered = [];
    private readonly ModuleServiceRegistry $services;

    public function __construct(
        private readonly ModuleRegistry $registry,
        private readonly ModuleFactory $factory,
        private readonly ModuleStorage $storage,
        private readonly ModuleDependencyResolver $dependencies
    ) {
        $this->services = new ModuleServiceRegistry();
    }

    public function boot(string $id, ApplicationContext $app): void
    {
        ModuleId::assertExternal($id);
        if (isset($this->registered[$id])) {
            throw new \LogicException('Duplicate runtime module id: ' . $id);
        }

        $record = $this->registry->get($id);
        if ($record === null) {
            throw new \LogicException('Module is not installed in the authoritative registry: ' . $id);
        }
        if (!$this->registry->canBoot($id)) {
            throw new \LogicException(sprintf('Module %s is not bootable from state %s.', $id, $record['state']));
        }

        $manifest = ModuleManifest::fromArray($record['manifest']);
        $module = $this->factory->create($manifest);
        $extensions = new ModuleExtensions(
            $id,
            $this->storage->templatesRoot($id),
            $this->storage->assetPath($id),
            $app->routes,
            $app->menus,
            $app->api,
            $app->templates,
            $app->blocks,
            $app->configRegistry,
            $app->translationRegistry,
            $app->assets,
            $app->events,
            $app->scheduledTasks,
            $this->services
        );

        try {
            $module->register(new ModuleContext($app, $id, $manifest->databasePrefix, $extensions, $this));
        } catch (\Throwable $throwable) {
            $extensions->rollback();
            $this->factory->release($id);
            throw $throwable;
        }

        $this->registered[$id] = ['module' => $module, 'extensions' => $extensions];
    }

    public function unregister(string $id): void
    {
        ModuleId::assertExternal($id);
        if (!isset($this->registered[$id])) {
            $this->services->removeOwner($id);
            $this->factory->release($id);
            return;
        }

        $this->registered[$id]['extensions']->rollback();
        unset($this->registered[$id]);
        $this->factory->release($id);
    }

    public function has(string $id): bool
    {
        ModuleId::assertExternal($id);
        return isset($this->registered[$id]);
    }

    public function optionalService(
        string $consumerId,
        string $dependencyId,
        string $name,
        string $contract
    ): ?object {
        ModuleId::assertExternal($consumerId);
        ModuleId::assertExternal($dependencyId);

        if (!$this->dependencies->isOptionalDependencyAvailable($consumerId, $dependencyId)) {
            return null;
        }
        if (!$this->has($dependencyId)) {
            return null;
        }

        $service = $this->services->get($dependencyId, $name);
        if ($service === null) {
            return null;
        }
        if (!is_a($service, $contract)) {
            throw new \LogicException(sprintf(
                'Module service %s:%s does not implement expected contract %s.',
                $dependencyId,
                $name,
                $contract
            ));
        }

        return $service;
    }

    /** @return list<string> */
    public function ids(): array
    {
        return array_keys($this->registered);
    }
}
