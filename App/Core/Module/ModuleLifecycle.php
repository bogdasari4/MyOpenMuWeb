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

final readonly class ModuleLifecycle
{
    public function __construct(
        private ModuleRegistry $registry,
        private ModuleDependencyResolver $dependencies,
        private ModuleFactory $factory,
        private ModuleMigrationRunner $migrations,
        private ModuleRuntime $runtime,
        private ModuleStorage $storage,
        private ModuleDatabaseOwnership $databaseOwnership,
        private ModuleOperationLock $operationLock
    ) {
    }

    public function enable(string $id, ApplicationContext $app): array
    {
        ModuleId::assertExternal($id);
        return $this->operationLock->exclusive(fn(): array => $this->enableUnlocked($id, $app));
    }

    public function disable(string $id, ApplicationContext $app): array
    {
        ModuleId::assertExternal($id);
        return $this->operationLock->exclusive(fn(): array => $this->disableUnlocked($id, $app));
    }

    /** @return list<string> */
    public function bootEnabled(ApplicationContext $app): array
    {
        return $this->operationLock->shared(fn(): array => $this->bootEnabledUnlocked($app));
    }

    /** @return list<string> */
    private function bootEnabledUnlocked(ApplicationContext $app): array
    {
        $plan = $this->dependencies->enabledBootPlan();
        foreach ($plan['errors'] as $id => $error) {
            try {
                $this->registry->markBroken($id, 'Dependency resolution failed: ' . $error);
            } catch (\Throwable) {
            }
        }

        $booted = [];
        foreach ($plan['order'] as $id) {
            $missingRuntimeDependency = null;
            foreach ($this->dependencies->requiredDependencies($id) as $dependencyId) {
                if (!$this->runtime->has($dependencyId)) {
                    $missingRuntimeDependency = $dependencyId;
                    break;
                }
            }
            if ($missingRuntimeDependency !== null) {
                $this->registry->markBroken($id, 'Required dependency failed to boot: ' . $missingRuntimeDependency);
                continue;
            }

            try {
                $record = $this->registry->get($id);
                if ($record === null || $record['state'] !== ModuleRegistry::STATE_ENABLED) {
                    continue;
                }
                $manifest = ModuleManifest::fromArray($record['manifest']);
                $this->databaseOwnership->claim($manifest);
                $this->migrations->assertComplete($manifest);
                $this->runtime->boot($id, $app);
                $booted[] = $id;
            } catch (\Throwable $throwable) {
                $this->runtime->unregister($id);
                try {
                    $this->registry->markBroken($id, 'Boot failed: ' . $throwable->getMessage());
                } catch (\Throwable) {
                }
            }
        }

        return $booted;
    }

    private function enableUnlocked(string $id, ApplicationContext $app): array
    {
        $record = $this->registry->get($id);
        if ($record === null) {
            throw new \LogicException('Module is not installed: ' . $id);
        }
        if (!in_array($record['state'], [ModuleRegistry::STATE_INSTALLED, ModuleRegistry::STATE_DISABLED], true)) {
            throw new \LogicException(sprintf('Module %s cannot be enabled from state %s.', $id, $record['state']));
        }

        $this->dependencies->assertCanEnable($id);
        $manifest = ModuleManifest::fromArray($record['manifest']);
        $this->databaseOwnership->claim($manifest);
        $context = new ModuleLifecycleContext($app, $id, $this->storage->dataPath($id), $manifest->databasePrefix);
        $module = null;

        try {
            $this->migrations->runPending($manifest, $app);
            $module = $this->factory->create($manifest);
            $module->activate($context);
            return $this->registry->markEnabled($id);
        } catch (\Throwable $throwable) {
            if ($module instanceof ModuleInterface) {
                try {
                    $module->deactivate($context);
                } catch (\Throwable) {
                }
            }
            try {
                $this->registry->markBroken($id, 'Enable failed: ' . $throwable->getMessage());
            } catch (\Throwable) {
            }
            throw $throwable;
        } finally {
            $this->factory->release($id);
        }
    }

    private function disableUnlocked(string $id, ApplicationContext $app): array
    {
        $record = $this->registry->get($id);
        if ($record === null || $record['state'] !== ModuleRegistry::STATE_ENABLED) {
            throw new \LogicException('Only an enabled module can be disabled: ' . $id);
        }
        $this->dependencies->assertCanDisable($id);

        $manifest = ModuleManifest::fromArray($record['manifest']);
        $module = null;
        $context = new ModuleLifecycleContext($app, $id, $this->storage->dataPath($id), $manifest->databasePrefix);

        try {
            $module = $this->factory->create($manifest);
            $module->deactivate($context);
            $updated = $this->registry->markDisabled($id);
            $this->runtime->unregister($id);
            return $updated;
        } catch (\Throwable $throwable) {
            $this->runtime->unregister($id);
            try {
                $this->registry->markBroken($id, 'Disable failed: ' . $throwable->getMessage());
            } catch (\Throwable) {
            }
            throw $throwable;
        } finally {
            $this->factory->release($id);
        }
    }

}
