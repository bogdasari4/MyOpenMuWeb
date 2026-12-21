<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Admin;

use App\Core\Http\HttpException;
use App\Core\Module\{ModuleId, ModuleManifest, ModulePackageValidator, ModuleRegistry};

final class AdminModulePage extends AdminPage
{
    public function getInfo(): array
    {
        $this->requireAdmin();
        $id = (string) $this->parameter('id', '');
        try {
            ModuleId::assertExternal($id);
        } catch (\InvalidArgumentException) {
            throw new HttpException(404, $this->translated('admin.module.errors.notFound'));
        }

        $record = $this->app->moduleRegistry->get($id);
        if ($record === null) {
            throw new HttpException(404, $this->translated('admin.module.errors.notFound'));
        }

        $actionError = null;
        $actionErrorDetail = null;
        $actionCompleted = false;
        if ($this->app->request->isMethod('POST')) {
            try {
                $this->handleAction($id);
                $actionCompleted = true;
            } catch (\Throwable $exception) {
                $localized = $this->localizedOperationError($exception, 'admin.module.operationFailed');
                $actionError = $localized['message'];
                $actionErrorDetail = $localized['detail'];
                $record = $this->app->moduleRegistry->get($id) ?? $record;
            }

            if ($actionCompleted) {
                $record = $this->app->moduleRegistry->get($id);
                $this->redirect(
                    $record === null ? $this->adminPath('modules') : $this->adminPath('modules/' . rawurlencode($id)),
                    303
                );
            }
        }

        $manifest = ModuleManifest::fromArray($record['manifest']);
        $records = $this->app->moduleRegistry->all();

        $dependencies = [];
        foreach ($manifest->dependencies as $dependencyId => $constraint) {
            $dependencies[] = $this->dependency($dependencyId, $constraint, $records);
        }
        $optionalDependencies = [];
        foreach ($manifest->optionalDependencies as $dependencyId => $constraint) {
            $optionalDependencies[] = $this->dependency($dependencyId, $constraint, $records);
        }

        $canEnable = in_array($record['state'], [ModuleRegistry::STATE_INSTALLED, ModuleRegistry::STATE_DISABLED], true);
        $canDisable = $record['state'] === ModuleRegistry::STATE_ENABLED;
        $actionReason = null;
        $actionReasonDetail = null;
        try {
            if ($canEnable) {
                $this->app->moduleDependencies->assertCanEnable($id);
            } elseif ($canDisable) {
                $this->app->moduleDependencies->assertCanDisable($id);
            }
        } catch (\LogicException $exception) {
            $actionReason = $this->translated('admin.module.dependencyActionBlocked');
            $actionReasonDetail = $exception->getMessage();
            $canEnable = false;
            $canDisable = false;
        }

        $dependents = $this->app->moduleDependencies->installedDependents($id);
        $enabled = $record['state'] === ModuleRegistry::STATE_ENABLED;
        $canMaintain = !$enabled;
        $canUninstall = $canMaintain && $dependents === [];
        $uninstallReason = $enabled
            ? $this->translated('admin.module.disableBeforeUninstall')
            : ($dependents !== []
                ? $this->translated('admin.module.requiredBy', ['modules' => implode(', ', $dependents)])
                : null);

        $config = null;
        if ($this->app->configRegistry->ownerOf($id) === $id) {
            $config = $this->app->configRegistry->get($id);
        }

        $migrations = [];
        foreach ($this->app->moduleMigrationLedger->all($id) as $migrationId => $migration) {
            $migration['stateLabel'] = $this->migrationStateLabel((string) ($migration['state'] ?? ''));
            $migrations[$migrationId] = $migration;
        }

        $registryErrorDetail = is_string($record['error'] ?? null) && trim((string) $record['error']) !== ''
            ? (string) $record['error']
            : null;
        $text = $this->app->translator->get('admin.module', []);

        return $this->adminData('modules', [
            'module' => [
                'id' => $id,
                'name' => $manifest->name,
                'version' => $manifest->version,
                'databasePrefix' => $manifest->databasePrefix,
                'coreApi' => $manifest->coreApi,
                'entry' => $manifest->entryClass,
                'namespace' => $manifest->autoloadNamespace,
                'autoloadPath' => $manifest->autoloadPath,
                'state' => $record['state'],
                'stateLabel' => $this->moduleStateLabel((string) $record['state']),
                'error' => $registryErrorDetail === null ? null : $this->translated('admin.module.registryError'),
                'errorDetail' => $registryErrorDetail,
                'dependencies' => $dependencies,
                'optionalDependencies' => $optionalDependencies,
                'dependents' => $dependents,
                'enabledDependents' => $this->app->moduleDependencies->enabledDependents($id),
                'migrations' => $migrations,
                'config' => $config,
                'canEnable' => $canEnable,
                'canDisable' => $canDisable,
                'actionReason' => $actionReason,
                'actionReasonDetail' => $actionReasonDetail,
                'actionError' => $actionError,
                'actionErrorDetail' => $actionErrorDetail,
                'canUpdate' => $canMaintain,
                'canRollback' => $canMaintain && $this->app->moduleUpdater->hasRollbackPoint($id),
                'canUninstall' => $canUninstall,
                'uninstallReason' => $uninstallReason,
                'maxPackageMb' => (int) (ModulePackageValidator::DEFAULT_MAX_ARCHIVE_BYTES / 1024 / 1024),
                'text' => is_array($text) ? $text : [],
            ],
        ]);
    }

    private function handleAction(string $id): void
    {
        $action = $this->app->request->postString('action');
        switch ($action) {
            case 'enable':
                $this->app->moduleLifecycle->enable($id, $this->app);
                return;
            case 'disable':
                $this->app->moduleLifecycle->disable($id, $this->app);
                return;
            case 'update':
                $this->app->moduleUpdater->update(
                    $id,
                    $this->uploadedModulePackage(),
                    $this->modulePackageTrustVerifier()
                );
                return;
            case 'rollback':
                $this->requireConfirmation();
                $this->app->moduleUpdater->rollback($id);
                return;
            case 'uninstall':
                $this->requireConfirmation();
                $this->app->moduleInstaller->uninstall($id, $this->app->request->postString('dataPolicy'));
                return;
            default:
                throw new \InvalidArgumentException('admin.module.errors.unknownAction');
        }
    }

    private function requireConfirmation(): void
    {
        if ($this->app->request->postString('confirm') !== '1') {
            throw new \InvalidArgumentException('admin.module.errors.confirmDangerous');
        }
    }

    private function dependency(string $id, string $constraint, array $records): array
    {
        $record = $records[$id] ?? null;
        $state = is_array($record) ? (string) $record['state'] : null;
        return [
            'id' => $id,
            'constraint' => $constraint,
            'state' => $state,
            'stateLabel' => $this->moduleStateLabel($state),
            'version' => is_array($record) ? ModuleManifest::fromArray($record['manifest'])->version : null,
        ];
    }
}
