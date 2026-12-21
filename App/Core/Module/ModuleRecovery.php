<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Module;

use App\Core\Database\Database;

final readonly class ModuleRecovery
{
    public function __construct(
        private ModuleStorage $storage,
        private ModuleRegistry $registry,
        private ModuleMigrationLedger $migrations,
        private ModuleDatabaseOwnership $databaseOwnership,
        private Database $database,
        private ModuleOperationLock $operationLock
    ) {
    }

    /** @return list<string> */
    public function reconcile(): array
    {
        return $this->operationLock->exclusive(function (): array {
            $this->storage->ensureDirectory($this->storage->modulesRoot());
            $this->storage->ensureDirectory($this->storage->dataRoot());
            $actions = [];

            $this->recoverStaging($actions);
            $this->recoverInstallMarkers($actions);
            $this->reconcileRegistryPackages($actions);
            $this->reconcileMigrationState($actions);

            return $actions;
        });
    }

    private function recoverStaging(array &$actions): void
    {
        $root = $this->storage->stagingRoot();
        if (!is_dir($root)) {
            return;
        }

        $entries = [];
        foreach (new \FilesystemIterator($root, \FilesystemIterator::SKIP_DOTS) as $entry) {
            $entries[$entry->getFilename()] = $entry->getPathname();
        }
        ksort($entries);

        foreach ($entries as $name => $path) {
            if (preg_match('/^update-backup-(.+)-[a-f0-9]{16}$/', $name, $match) === 1) {
                $this->recoverInterruptedUpdate($path, $match[1], $actions);
                unset($entries[$name]);
            }
        }

        foreach ($entries as $name => $path) {
            if (preg_match('/^rollback-current-(.+)-[a-f0-9]{16}$/', $name, $match) === 1) {
                $this->recoverInterruptedRollback($path, $match[1], $actions);
                unset($entries[$name]);
            }
        }

        foreach ($entries as $name => $path) {
            if (preg_match('/^install-(.+)-[a-f0-9]{16}$/', $name, $match) === 1) {
                $this->storage->removeTree($path);
                $actions[] = 'removed interrupted install staging for ' . $match[1];
                continue;
            }

            if (preg_match('/^remove-package-(.+)-[a-f0-9]{16}$/', $name, $match) === 1) {
                $id = $match[1];
                ModuleId::assertExternal($id);
                $live = $this->storage->modulePath($id);
                if ($this->registry->get($id) !== null && !file_exists($live) && !is_link($live)) {
                    if (!$this->storage->movePath($path, $live)) {
                        throw new \RuntimeException('Unable to recover interrupted module uninstall package: ' . $id);
                    }
                    $actions[] = 'restored interrupted uninstall package for ' . $id;
                } else {
                    $this->storage->removeTree($path);
                    $actions[] = 'completed interrupted uninstall package cleanup for ' . $id;
                }
                continue;
            }

            if (preg_match('/^remove-data-(.+)-[a-f0-9]{16}$/', $name, $match) === 1) {
                $id = $match[1];
                ModuleId::assertExternal($id);
                $data = $this->storage->dataPath($id);
                if ($this->registry->get($id) !== null) {
                    if (!file_exists($data) && !is_link($data)) {
                        if (!$this->storage->movePath($path, $data)) {
                            throw new \RuntimeException('Unable to recover interrupted module uninstall data: ' . $id);
                        }
                        $actions[] = 'restored interrupted uninstall data for ' . $id;
                    } else {
                        $this->storage->removeTree($path);
                        $actions[] = 'removed stale interrupted uninstall data for ' . $id;
                    }
                } else {
                    $this->databaseOwnership->purgeStagedData($this->database, $id, $path);
                    $this->storage->removeTree($path);
                    $actions[] = 'completed interrupted uninstall data cleanup for ' . $id;
                }
                continue;
            }

            if (preg_match('/^(?:update-new|old-backup|rollback-failed|failed-update)-(.+)-[a-f0-9]{16}$/', $name, $match) === 1) {
                ModuleId::assertExternal($match[1]);
                $this->storage->removeTree($path);
                $actions[] = 'removed non-authoritative module operation staging for ' . $match[1];
            }
        }
    }

    private function recoverInterruptedUpdate(string $staging, string $id, array &$actions): void
    {
        ModuleId::assertExternal($id);
        $record = $this->registry->get($id);
        if ($record === null) {
            throw new \RuntimeException('Cannot recover interrupted update without registry state: ' . $id);
        }

        $live = $this->storage->modulePath($id);
        $backupPackage = $staging . DIRECTORY_SEPARATOR . 'Package';
        $backupTarget = $this->storage->backupPath($id);

        try {
            $backup = ModuleUpdateBackup::read($staging, $id);
        } catch (\Throwable $metadataFailure) {
            $recordManifest = ModuleManifest::fromArray($record['manifest']);
            if ($this->manifestAt($live)?->toArray() === $recordManifest->toArray()) {
                $this->storage->removeTree($staging);
                $actions[] = 'removed incomplete update staging for ' . $id;
                return;
            }
            if (!file_exists($live) && is_dir($backupPackage)
                && $this->manifestAt($backupPackage)?->toArray() === $recordManifest->toArray()) {
                if (!$this->storage->movePath($backupPackage, $live)) {
                    throw new \RuntimeException('Unable to restore module package from incomplete update staging: ' . $id, 0, $metadataFailure);
                }
                $this->storage->removeTree($staging);
                $actions[] = 'restored package from incomplete update staging for ' . $id;
                return;
            }
            throw new \RuntimeException('Interrupted update metadata is unusable for ' . $id . '.', 0, $metadataFailure);
        }

        $previous = $backup['previousRecord'];
        $previousManifest = ModuleManifest::fromArray($previous['manifest']);
        $updatedTo = ModuleManifest::fromArray($backup['updatedToManifest']);
        $recordManifest = ModuleManifest::fromArray($record['manifest']);
        $liveManifest = $this->manifestAt($live);

        if ($recordManifest->toArray() === $previousManifest->toArray()) {
            if ($liveManifest?->toArray() === $previousManifest->toArray()) {
                $this->storage->removeTree($staging);
                $actions[] = 'discarded uncommitted update staging for ' . $id;
                return;
            }

            if ($liveManifest?->toArray() === $updatedTo->toArray()) {
                $failedCandidate = $this->storage->stagingPath('failed-update', $id);
                if (!$this->storage->movePath($live, $failedCandidate) || !$this->storage->movePath($backupPackage, $live)) {
                    throw new \RuntimeException('Unable to roll back interrupted module update: ' . $id);
                }
                $this->storage->removeTree($failedCandidate);
                $this->storage->removeTree($staging);
                $actions[] = 'rolled back interrupted update before registry commit for ' . $id;
                return;
            }

            if ($liveManifest === null && is_dir($backupPackage)) {
                if (!$this->storage->movePath($backupPackage, $live)) {
                    throw new \RuntimeException('Unable to restore previous package after interrupted update: ' . $id);
                }
                $this->storage->removeTree($staging);
                $actions[] = 'restored previous package after interrupted update for ' . $id;
                return;
            }

            throw new \RuntimeException('Interrupted update conflicts with authoritative registry state: ' . $id);
        }

        if ($recordManifest->toArray() === $updatedTo->toArray()) {
            if ($liveManifest?->toArray() === $updatedTo->toArray()) {
                if (file_exists($backupTarget) || is_link($backupTarget)) {
                    $this->storage->removeTree($backupTarget);
                }
                if (!$this->storage->movePath($staging, $backupTarget)) {
                    throw new \RuntimeException('Unable to commit recovered module rollback backup: ' . $id);
                }
                $actions[] = 'committed rollback backup after interrupted update for ' . $id;
                return;
            }

            if (($liveManifest === null || $liveManifest->toArray() === $previousManifest->toArray()) && is_dir($backupPackage)) {
                if ($liveManifest !== null) {
                    $this->storage->removeTree($live);
                }
                if (!$this->storage->movePath($backupPackage, $live)) {
                    throw new \RuntimeException('Unable to restore previous package while reverting interrupted update: ' . $id);
                }
                $this->registry->replace($previousManifest, $previous['state'], $previous['error']);
                $this->storage->removeTree($staging);
                $actions[] = 'reverted interrupted update with missing candidate package for ' . $id;
                return;
            }

            throw new \RuntimeException('Interrupted committed update has an invalid live package: ' . $id);
        }

        if ($liveManifest?->toArray() === $recordManifest->toArray()) {
            $this->storage->removeTree($staging);
            $actions[] = 'removed stale update staging for ' . $id;
            return;
        }

        throw new \RuntimeException('Interrupted update cannot be reconciled to registry state: ' . $id);
    }

    private function recoverInterruptedRollback(string $currentStaging, string $id, array &$actions): void
    {
        ModuleId::assertExternal($id);
        $record = $this->registry->get($id);
        if ($record === null) {
            throw new \RuntimeException('Cannot recover interrupted rollback without registry state: ' . $id);
        }

        $live = $this->storage->modulePath($id);
        $backupRoot = $this->storage->backupPath($id);
        $recordManifest = ModuleManifest::fromArray($record['manifest']);
        $currentManifest = $this->manifestAt($currentStaging);
        $liveManifest = $this->manifestAt($live);

        if (!is_dir($backupRoot) || is_link($backupRoot)) {
            if ($liveManifest?->toArray() === $recordManifest->toArray()) {
                $this->storage->removeTree($currentStaging);
                $actions[] = 'removed stale rollback staging for ' . $id;
                return;
            }
            if ($liveManifest === null && $currentManifest?->toArray() === $recordManifest->toArray()) {
                if (!$this->storage->movePath($currentStaging, $live)) {
                    throw new \RuntimeException('Unable to restore current module after interrupted rollback: ' . $id);
                }
                $actions[] = 'restored current module after interrupted rollback for ' . $id;
                return;
            }
            throw new \RuntimeException('Interrupted rollback has no usable rollback metadata: ' . $id);
        }

        $backup = ModuleUpdateBackup::read($backupRoot, $id);
        $previous = $backup['previousRecord'];
        $previousManifest = ModuleManifest::fromArray($previous['manifest']);
        $updatedTo = ModuleManifest::fromArray($backup['updatedToManifest']);
        $backupPackage = $backupRoot . DIRECTORY_SEPARATOR . 'Package';

        if ($recordManifest->toArray() === $updatedTo->toArray()) {
            if ($liveManifest?->toArray() === $previousManifest->toArray() && !is_dir($backupPackage)) {
                if (!$this->storage->movePath($live, $backupPackage)) {
                    throw new \RuntimeException('Unable to restore rollback package after interrupted rollback: ' . $id);
                }
                $liveManifest = null;
            }
            if ($liveManifest !== null && $liveManifest->toArray() !== $updatedTo->toArray()) {
                throw new \RuntimeException('Interrupted rollback live package conflicts with current registry state: ' . $id);
            }
            if ($liveManifest === null) {
                if ($currentManifest?->toArray() !== $updatedTo->toArray() || !$this->storage->movePath($currentStaging, $live)) {
                    throw new \RuntimeException('Unable to restore current package after interrupted rollback: ' . $id);
                }
            } else {
                $this->storage->removeTree($currentStaging);
            }
            $actions[] = 'rolled back interrupted rollback operation for ' . $id;
            return;
        }

        if ($recordManifest->toArray() === $previousManifest->toArray()) {
            if ($liveManifest === null && is_dir($backupPackage)
                && $this->manifestAt($backupPackage)?->toArray() === $previousManifest->toArray()) {
                if (!$this->storage->movePath($backupPackage, $live)) {
                    throw new \RuntimeException('Unable to complete interrupted module rollback: ' . $id);
                }
                $liveManifest = $previousManifest;
            }
            if ($liveManifest?->toArray() !== $previousManifest->toArray()) {
                throw new \RuntimeException('Interrupted rollback did not leave the restored package live: ' . $id);
            }
            $this->storage->removeTree($currentStaging);
            $this->storage->removeTree($backupRoot);
            $actions[] = 'completed interrupted rollback cleanup for ' . $id;
            return;
        }

        throw new \RuntimeException('Interrupted rollback cannot be reconciled to registry state: ' . $id);
    }

    private function manifestAt(string $root): ?ModuleManifest
    {
        if (!is_dir($root) || is_link($root)) {
            return null;
        }
        $file = rtrim($root, '/\\') . DIRECTORY_SEPARATOR . 'module.json';
        if (!is_file($file)) {
            return null;
        }
        try {
            return ModuleManifest::fromFile($file);
        } catch (\Throwable) {
            return null;
        }
    }

    private function recoverInstallMarkers(array &$actions): void
    {
        $root = $this->storage->modulesRoot();
        $iterator = new \FilesystemIterator($root, \FilesystemIterator::SKIP_DOTS);
        foreach ($iterator as $entry) {
            if (!$entry->isDir() || $entry->isLink()) {
                continue;
            }

            $id = $entry->getFilename();
            try {
                ModuleId::assertExternal($id);
            } catch (\InvalidArgumentException) {
                continue;
            }

            $marker = $this->storage->operationMarker($id);
            if (!is_file($marker)) {
                continue;
            }

            $record = $this->registry->get($id);
            if ($record === null) {
                $this->storage->removeTree($entry->getPathname());
                $actions[] = 'rolled back interrupted live install for ' . $id;
                continue;
            }

            if (!@unlink($marker)) {
                throw new \RuntimeException('Unable to clear completed module install recovery marker: ' . $id);
            }
            $actions[] = 'cleared completed install marker for ' . $id;
        }
    }

    private function reconcileRegistryPackages(array &$actions): void
    {
        foreach ($this->registry->all() as $id => $record) {
            try {
                $root = $this->storage->assertLivePackage($id);
                $manifestFile = $root . DIRECTORY_SEPARATOR . 'module.json';
                if (!is_file($manifestFile)) {
                    throw new \RuntimeException('module.json is missing');
                }
                $manifest = ModuleManifest::fromFile($manifestFile);
                if ($manifest->toArray() !== ModuleManifest::fromArray($record['manifest'])->toArray()) {
                    throw new \RuntimeException('live package manifest does not match registry metadata');
                }
            } catch (\Throwable $throwable) {
                $message = 'Package reconciliation failed: ' . $throwable->getMessage();
                if ($record['state'] !== ModuleRegistry::STATE_BROKEN || $record['error'] !== $message) {
                    $this->registry->markBroken($id, $message);
                    $actions[] = 'marked broken package state for ' . $id;
                }
            }
        }
    }

    private function reconcileMigrationState(array &$actions): void
    {
        foreach ($this->registry->all() as $id => $record) {
            if ($record['state'] === ModuleRegistry::STATE_INCOMPATIBLE) {
                continue;
            }

            $manifest = ModuleManifest::fromArray($record['manifest']);
            $ledger = $this->migrations->all($id);
            foreach ($ledger as $migrationId => $migration) {
                if (!array_key_exists($migrationId, $manifest->migrations)) {
                    $message = 'Migration reconciliation failed: ledger contains undeclared migration ' . $migrationId . '.';
                    $this->registry->markBroken($id, $message);
                    $actions[] = 'marked broken migration lineage for ' . $id;
                    continue 2;
                }
                if (in_array($migration['state'], [ModuleMigrationLedger::STATE_RUNNING, ModuleMigrationLedger::STATE_FAILED], true)) {
                    $message = sprintf(
                        'Migration reconciliation failed: %s is %s and requires explicit repair.',
                        $migrationId,
                        $migration['state']
                    );
                    $this->registry->markBroken($id, $message);
                    $actions[] = 'marked interrupted migration for ' . $id;
                    continue 2;
                }
            }

            if ($record['state'] === ModuleRegistry::STATE_ENABLED) {
                foreach (array_keys($manifest->migrations) as $migrationId) {
                    if (($ledger[$migrationId]['state'] ?? null) !== ModuleMigrationLedger::STATE_APPLIED) {
                        $this->registry->markBroken($id, 'Migration reconciliation failed: enabled module has unapplied migration ' . $migrationId . '.');
                        $actions[] = 'marked enabled module with unapplied migration for ' . $id;
                        continue 2;
                    }
                }
            }
        }
    }
}
