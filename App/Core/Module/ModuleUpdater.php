<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Module;

final readonly class ModuleUpdater
{
    public function __construct(
        private ModuleStorage $storage,
        private ModuleRegistry $registry,
        private ModulePackageValidator $validator,
        private ModuleDependencyResolver $dependencies,
        private ModuleMigrationLedger $migrationLedger,
        private ModuleDatabaseOwnership $databaseOwnership,
        private ModuleOperationLock $operationLock
    ) {
    }

    public function update(string $id, string $packageFile, ModulePackageTrustVerifier $trustVerifier): array
    {
        ModuleId::assertExternal($id);
        $trustVerifier->verify($packageFile);
        $package = $this->validator->validate($packageFile);
        if ($package->manifest->id !== $id) {
            throw new \LogicException(sprintf('Update package id %s does not match installed module %s.', $package->manifest->id, $id));
        }

        return $this->operationLock->exclusive(function () use ($id, $package): array {
            $current = $this->requireUpdatableRecord($id);
            $currentManifest = ModuleManifest::fromArray($current['manifest']);
            $candidate = $package->manifest;

            if (!$candidate->isCompatibleWithCoreApi(ModuleRuntime::CORE_MODULE_API)) {
                throw new \LogicException(sprintf(
                    'Candidate module %s requires CORE_MODULE_API %d; current version is %d.',
                    $id,
                    $candidate->coreApi,
                    ModuleRuntime::CORE_MODULE_API
                ));
            }
            if (version_compare($candidate->version, $currentManifest->version, '<=')) {
                throw new \LogicException(sprintf(
                    'Module update requires a newer version than %s; candidate is %s.',
                    $currentManifest->version,
                    $candidate->version
                ));
            }

            $this->assertMigrationLineage($currentManifest, $candidate);
            $this->databaseOwnership->assertCanReplace($currentManifest, $candidate);
            $this->dependencies->assertCanReplace($id, $candidate);
            $this->storage->prepare();

            $live = $this->storage->assertLivePackage($id);
            $candidateStaging = $this->storage->stagingPath('update-new', $id);
            $backupStaging = $this->storage->stagingPath('update-backup', $id);
            $backupTarget = $this->storage->backupPath($id);
            $previousBackup = null;
            $switched = false;

            try {
                $package->extractTo($candidateStaging);
                $this->storage->ensureDirectory($backupStaging);
                ModuleUpdateBackup::write($backupStaging, $id, $current, $candidate);

                $backupPackage = $backupStaging . DIRECTORY_SEPARATOR . 'Package';
                if (!$this->storage->movePath($live, $backupPackage)) {
                    throw new \RuntimeException('Unable to stage the previous module package for update: ' . $id);
                }
                if (!$this->storage->movePath($candidateStaging, $live)) {
                    $this->storage->movePath($backupPackage, $live);
                    throw new \RuntimeException('Unable to atomically activate the candidate module package: ' . $id);
                }
                $switched = true;

                $targetState = $current['state'] === ModuleRegistry::STATE_DISABLED
                    ? ModuleRegistry::STATE_DISABLED
                    : ModuleRegistry::STATE_INSTALLED;
                $updated = $this->registry->replace($candidate, $targetState);

                if (file_exists($backupTarget) || is_link($backupTarget)) {
                    if (!is_dir($backupTarget) || is_link($backupTarget)) {
                        throw new \RuntimeException('Module rollback backup path is invalid: ' . $id);
                    }
                    $previousBackup = $this->storage->stagingPath('old-backup', $id);
                    if (!$this->storage->movePath($backupTarget, $previousBackup)) {
                        throw new \RuntimeException('Unable to stage previous rollback backup: ' . $id);
                    }
                }

                if (!$this->storage->movePath($backupStaging, $backupTarget)) {
                    if ($previousBackup !== null) {
                        $this->storage->movePath($previousBackup, $backupTarget);
                        $previousBackup = null;
                    }
                    throw new \RuntimeException('Unable to commit module rollback backup: ' . $id);
                }

                if ($previousBackup !== null) {
                    try {
                        $this->storage->removeTree($previousBackup);
                    } catch (\Throwable) {
                        // The new rollback point is already committed. A stale old backup in Staging is non-authoritative.
                    }
                }

                return $updated;
            } catch (\Throwable $throwable) {
                if ($switched) {
                    $this->restoreFailedUpdate($id, $live, $backupStaging, $backupTarget, $previousBackup, $current, $throwable);
                }

                $this->cleanupIfExists($candidateStaging);
                $this->cleanupIfExists($backupStaging);
                if ($previousBackup !== null && (file_exists($previousBackup) || is_link($previousBackup))
                    && !file_exists($backupTarget) && !is_link($backupTarget)) {
                    $this->storage->movePath($previousBackup, $backupTarget);
                }
                throw $throwable;
            }
        });
    }

    public function hasRollbackPoint(string $id): bool
    {
        ModuleId::assertExternal($id);
        $backup = $this->storage->backupPath($id);
        return is_dir($backup) && !is_link($backup);
    }

    public function rollback(string $id): array
    {
        ModuleId::assertExternal($id);
        return $this->operationLock->exclusive(function () use ($id): array {
            $current = $this->requireUpdatableRecord($id);
            $currentManifest = ModuleManifest::fromArray($current['manifest']);
            $backupRoot = $this->storage->backupPath($id);
            $backup = ModuleUpdateBackup::read($backupRoot, $id);
            $previousRecord = $backup['previousRecord'];
            $previousManifest = ModuleManifest::fromArray($previousRecord['manifest']);
            $updatedTo = ModuleManifest::fromArray($backup['updatedToManifest']);

            if ($updatedTo->toArray() !== $currentManifest->toArray()) {
                throw new \LogicException('Rollback backup does not match the currently installed module version: ' . $id);
            }

            $this->assertMigrationLineage($previousManifest, $currentManifest);
            $this->assertRollbackMigrationSafety($currentManifest, $previousManifest);
            $this->databaseOwnership->assertCanRollback($currentManifest, $previousManifest);
            $this->dependencies->assertCanReplace($id, $previousManifest);

            $live = $this->storage->assertLivePackage($id);
            $backupPackage = $backupRoot . DIRECTORY_SEPARATOR . 'Package';
            if (!is_dir($backupPackage) || is_link($backupPackage)) {
                throw new \RuntimeException('Rollback package is missing or invalid: ' . $id);
            }
            $backupManifestFile = $backupPackage . DIRECTORY_SEPARATOR . 'module.json';
            if (!is_file($backupManifestFile) || ModuleManifest::fromFile($backupManifestFile)->toArray() !== $previousManifest->toArray()) {
                throw new \RuntimeException('Rollback package manifest does not match stored registry metadata: ' . $id);
            }

            $currentStaging = $this->storage->stagingPath('rollback-current', $id);
            if (!$this->storage->movePath($live, $currentStaging)) {
                throw new \RuntimeException('Unable to stage current module package for rollback: ' . $id);
            }
            if (!$this->storage->movePath($backupPackage, $live)) {
                $this->storage->movePath($currentStaging, $live);
                throw new \RuntimeException('Unable to atomically restore rollback package: ' . $id);
            }

            try {
                $restored = $this->registry->replace(
                    $previousManifest,
                    $previousRecord['state'],
                    $previousRecord['error']
                );
            } catch (\Throwable $throwable) {
                $failedRestore = $this->storage->stagingPath('rollback-failed', $id);
                $this->storage->movePath($live, $failedRestore);
                $packageRestored = $this->storage->movePath($currentStaging, $live);
                $backupRestored = $this->storage->movePath($failedRestore, $backupPackage);
                if (!$packageRestored || !$backupRestored) {
                    throw new \RuntimeException('Registry rollback failed and filesystem recovery also failed.', 0, $throwable);
                }
                throw $throwable;
            }

            $this->storage->removeTree($currentStaging);
            $this->storage->removeTree($backupRoot);
            return $restored;
        });
    }

    private function requireUpdatableRecord(string $id): array
    {
        $record = $this->registry->get($id);
        if ($record === null) {
            throw new \LogicException('Module is not installed: ' . $id);
        }
        if ($record['state'] === ModuleRegistry::STATE_ENABLED) {
            throw new \LogicException('Enabled module must be disabled before update or rollback: ' . $id);
        }
        return $record;
    }

    private function assertMigrationLineage(ModuleManifest $previous, ModuleManifest $candidate): void
    {
        $previousMigrations = $previous->migrations;
        $candidateMigrations = $candidate->migrations;
        if (count($candidateMigrations) < count($previousMigrations)) {
            throw new \LogicException('Module update cannot remove declared migrations: ' . $previous->id);
        }

        $candidatePrefix = array_slice($candidateMigrations, 0, count($previousMigrations), true);
        if ($candidatePrefix !== $previousMigrations) {
            throw new \LogicException('Module update must preserve existing migrations in their original order and classes: ' . $previous->id);
        }
    }

    private function assertRollbackMigrationSafety(ModuleManifest $current, ModuleManifest $previous): void
    {
        $newMigrationIds = array_slice(array_keys($current->migrations), count($previous->migrations));
        foreach ($newMigrationIds as $migrationId) {
            $state = $this->migrationLedger->state($current->id, $migrationId);
            if ($state !== null) {
                throw new \LogicException(sprintf(
                    'Rollback is unsafe because candidate-only migration %s/%s has state %s.',
                    $current->id,
                    $migrationId,
                    $state
                ));
            }
        }
    }

    private function restoreFailedUpdate(
        string $id,
        string $live,
        string $backupStaging,
        string $backupTarget,
        ?string $previousBackup,
        array $previousRecord,
        \Throwable $cause
    ): never {
        $oldPackage = null;
        foreach ([$backupStaging . DIRECTORY_SEPARATOR . 'Package', $backupTarget . DIRECTORY_SEPARATOR . 'Package'] as $candidate) {
            if (is_dir($candidate) && !is_link($candidate)) {
                $oldPackage = $candidate;
                break;
            }
        }

        $errors = [];
        $failedCandidate = null;
        if (is_dir($live) && !is_link($live)) {
            $failedCandidate = $this->storage->stagingPath('failed-update', $id);
            if (!$this->storage->movePath($live, $failedCandidate)) {
                $errors[] = 'candidate package could not be staged for recovery';
            }
        }
        if ($oldPackage === null || !$this->storage->movePath($oldPackage, $live)) {
            $errors[] = 'previous package could not be restored';
        }

        try {
            $previousManifest = ModuleManifest::fromArray($previousRecord['manifest']);
            $this->registry->replace($previousManifest, $previousRecord['state'], $previousRecord['error']);
        } catch (\Throwable $registryFailure) {
            $errors[] = 'previous registry record could not be restored: ' . $registryFailure->getMessage();
        }

        if ($failedCandidate !== null) {
            try {
                $this->storage->removeTree($failedCandidate);
            } catch (\Throwable) {
            }
        }

        $oldPackageParent = $oldPackage === null ? null : dirname($oldPackage);
        if ($oldPackageParent === $backupStaging) {
            $this->cleanupIfExists($backupStaging);
        } elseif ($oldPackageParent === $backupTarget) {
            $this->cleanupIfExists($backupTarget);
        }
        if ($previousBackup !== null && (file_exists($previousBackup) || is_link($previousBackup))
            && !file_exists($backupTarget) && !is_link($backupTarget)) {
            $this->storage->movePath($previousBackup, $backupTarget);
        }

        if ($errors !== []) {
            throw new \RuntimeException('Module update failed and recovery was incomplete: ' . implode('; ', $errors), 0, $cause);
        }
        throw $cause;
    }

    private function cleanupIfExists(string $path): void
    {
        if (!file_exists($path) && !is_link($path)) {
            return;
        }
        try {
            $this->storage->removeTree($path);
        } catch (\Throwable) {
        }
    }
}
