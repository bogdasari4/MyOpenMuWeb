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

final readonly class ModuleInstaller
{
    public function __construct(
        private ModuleStorage $storage,
        private ModuleRegistry $registry,
        private ModulePackageValidator $validator,
        private ModuleDependencyResolver $dependencies,
        private ModuleDatabaseOwnership $databaseOwnership,
        private Database $database,
        private ModuleOperationLock $operationLock
    ) {
    }

    public function install(string $packageFile, ModulePackageTrustVerifier $trustVerifier): array
    {
        $trustVerifier->verify($packageFile);
        $package = $this->validator->validate($packageFile);
        $id = $package->manifest->id;

        return $this->operationLock->exclusive(function () use ($package, $id): array {
            if ($this->registry->get($id) !== null) {
                throw new \LogicException('Module is already installed: ' . $id);
            }
            $this->databaseOwnership->assertCanInstall($package->manifest);

            $this->storage->prepare();
            $destination = $this->storage->modulePath($id);
            if (file_exists($destination) || is_link($destination)) {
                throw new \LogicException('Module destination already exists outside the registry: ' . $id);
            }

            $staging = $this->storage->stagingPath('install', $id);
            $package->extractTo($staging);
            $marker = $staging . DIRECTORY_SEPARATOR . '.core-operation.json';
            $markerPayload = json_encode(
                ['schema' => 1, 'operation' => 'install', 'moduleId' => $id],
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES
            ) . PHP_EOL;
            if (file_put_contents($marker, $markerPayload, LOCK_EX) === false) {
                $this->storage->removeTree($staging);
                throw new \RuntimeException('Unable to create module install recovery marker: ' . $id);
            }

            if (!$this->storage->movePath($staging, $destination)) {
                $this->storage->removeTree($staging);
                throw new \RuntimeException('Unable to atomically activate installed module package: ' . $id);
            }

            try {
                $record = $this->registry->recordInstalled($package->manifest);
                @unlink($this->storage->operationMarker($id));
                return $record;
            } catch (\Throwable $throwable) {
                try {
                    $this->storage->removeTree($destination);
                } catch (\Throwable $cleanup) {
                    throw new \RuntimeException(
                        'Module registry write failed and installed package rollback also failed: ' . $cleanup->getMessage(),
                        0,
                        $throwable
                    );
                }
                throw $throwable;
            }
        });
    }

    public function uninstall(string $id, string $dataPolicy): void
    {
        ModuleId::assertExternal($id);
        ModuleUninstallPolicy::assert($dataPolicy);

        $this->operationLock->exclusive(function () use ($id, $dataPolicy): void {
            $record = $this->registry->get($id);
            if ($record === null) {
                throw new \LogicException('Module is not installed: ' . $id);
            }
            if ($record['state'] === ModuleRegistry::STATE_ENABLED) {
                throw new \LogicException('Enabled module must be disabled before uninstall: ' . $id);
            }

            $dependents = $this->dependencies->installedDependents($id);
            if ($dependents !== []) {
                throw new \LogicException(sprintf('Module %s is required by installed module(s): %s.', $id, implode(', ', $dependents)));
            }

            $source = $this->storage->assertLivePackage($id);
            $packageTrash = $this->storage->stagingPath('remove-package', $id);
            $data = $this->storage->dataPath($id);
            $dataTrash = null;

            if (!$this->storage->movePath($source, $packageTrash)) {
                throw new \RuntimeException('Unable to stage module package removal: ' . $id);
            }

            if ($dataPolicy === ModuleUninstallPolicy::PURGE_DATA && (file_exists($data) || is_link($data))) {
                $dataTrash = $this->storage->stagingPath('remove-data', $id);
                if (!$this->storage->movePath($data, $dataTrash)) {
                    $this->storage->movePath($packageTrash, $source);
                    throw new \RuntimeException('Unable to stage module data removal: ' . $id);
                }
            }

            try {
                $this->registry->remove($id);
            } catch (\Throwable $throwable) {
                $packageRestored = $this->storage->movePath($packageTrash, $source);
                $dataRestored = $dataTrash === null || $this->storage->movePath($dataTrash, $data);
                if (!$packageRestored || !$dataRestored) {
                    throw new \RuntimeException('Module registry removal failed and filesystem rollback also failed.', 0, $throwable);
                }
                throw $throwable;
            }

            if ($dataTrash !== null) {
                $this->databaseOwnership->purgeStagedData($this->database, $id, $dataTrash);
            }

            $this->storage->removeTree($packageTrash);
            if ($dataTrash !== null) {
                $this->storage->removeTree($dataTrash);
            }

            $backup = $this->storage->backupPath($id);
            if (file_exists($backup) || is_link($backup)) {
                $this->storage->removeTree($backup);
            }
        });
    }
}
