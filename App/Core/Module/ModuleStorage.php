<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Module;

final readonly class ModuleStorage
{
    private string $modulesRoot;
    private string $dataRoot;
    private string $stagingRoot;
    private string $backupsRoot;

    public function __construct(string $modulesRoot, string $dataRoot)
    {
        $this->modulesRoot = rtrim($modulesRoot, '/\\') . DIRECTORY_SEPARATOR;
        $this->dataRoot = rtrim($dataRoot, '/\\') . DIRECTORY_SEPARATOR;
        $this->stagingRoot = $this->dataRoot . 'Staging' . DIRECTORY_SEPARATOR;
        $this->backupsRoot = $this->dataRoot . 'Backups' . DIRECTORY_SEPARATOR;
    }

    public function prepare(): void
    {
        $this->ensureDirectory($this->modulesRoot);
        $this->ensureDirectory($this->dataRoot);
        $this->ensureDirectory($this->stagingRoot);
        $this->ensureDirectory($this->backupsRoot);
    }

    public function modulesRoot(): string
    {
        return $this->modulesRoot;
    }

    public function dataRoot(): string
    {
        return $this->dataRoot;
    }

    public function stagingRoot(): string
    {
        return $this->stagingRoot;
    }

    public function modulePath(string $id): string
    {
        ModuleId::assertExternal($id);
        return $this->modulesRoot . $id;
    }

    public function dataPath(string $id): string
    {
        ModuleId::assertExternal($id);
        return $this->dataRoot . $id;
    }

    public function assetPath(string $id): string
    {
        return $this->modulePath($id) . DIRECTORY_SEPARATOR . 'Assets';
    }

    public function templatesRoot(string $id): string
    {
        return $this->modulePath($id) . DIRECTORY_SEPARATOR . 'Templates';
    }

    public function operationMarker(string $id): string
    {
        return $this->modulePath($id) . DIRECTORY_SEPARATOR . '.core-operation.json';
    }

    public function backupPath(string $id): string
    {
        ModuleId::assertExternal($id);
        return $this->backupsRoot . $id;
    }

    public function stagingPath(string $operation, string $id): string
    {
        ModuleId::assertExternal($id);
        if (preg_match('/^[a-z][a-z0-9-]{0,31}$/', $operation) !== 1) {
            throw new \InvalidArgumentException('Invalid module staging operation name: ' . $operation);
        }

        $this->ensureDirectory($this->stagingRoot);
        return $this->stagingRoot . $operation . '-' . $id . '-' . bin2hex(random_bytes(8));
    }

    public function assertLivePackage(string $id): string
    {
        $path = $this->modulePath($id);
        if (!is_dir($path) || is_link($path)) {
            throw new \RuntimeException('Installed module package directory is missing or invalid: ' . $id);
        }
        return $path;
    }

    public function ensureDirectory(string $path): void
    {
        if (!is_dir($path) && !mkdir($path, 0775, true) && !is_dir($path)) {
            throw new \RuntimeException('Unable to create module storage directory: ' . $path);
        }
    }

    public function movePath(string $source, string $target): bool
    {
        $attempts = PHP_OS_FAMILY === 'Windows' ? 10 : 1;
        for ($attempt = 0; $attempt < $attempts; $attempt++) {
            clearstatcache(true, $source);
            clearstatcache(true, $target);
            if (@rename($source, $target)) {
                return true;
            }
            if ($attempt + 1 < $attempts) {
                usleep(100_000);
            }
        }

        return false;
    }

    public function removeTree(string $path): void
    {
        if (!file_exists($path) && !is_link($path)) {
            return;
        }
        if (is_file($path) || is_link($path)) {
            if (!@unlink($path)) {
                throw new \RuntimeException('Unable to remove module path: ' . $path);
            }
            return;
        }

        $iterator = new \FilesystemIterator($path, \FilesystemIterator::SKIP_DOTS);
        foreach ($iterator as $entry) {
            $this->removeTree($entry->getPathname());
        }
        if (!@rmdir($path)) {
            throw new \RuntimeException('Unable to remove module directory: ' . $path);
        }
    }
}
