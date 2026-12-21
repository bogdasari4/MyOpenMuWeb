<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Module;

final class ModuleAutoloader
{
    /** @var array<string, array{namespace:string,root:string}> */
    private array $mappings = [];
    private bool $registered = false;
    private string $modulesRoot;

    public function __construct(string $modulesRoot)
    {
        $this->modulesRoot = rtrim($modulesRoot, '/\\') . DIRECTORY_SEPARATOR;
    }

    public function add(ModuleManifest $manifest): void
    {
        if (isset($this->mappings[$manifest->id])) {
            return;
        }

        $moduleRoot = $this->resolveModuleRoot($manifest->id);
        $autoloadRoot = realpath($moduleRoot . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $manifest->autoloadPath));
        if ($autoloadRoot === false || !is_dir($autoloadRoot)) {
            throw new \RuntimeException('Module autoload path is missing: ' . $manifest->id);
        }
        $autoloadRoot = rtrim($autoloadRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if (!str_starts_with($autoloadRoot, $moduleRoot)) {
            throw new \RuntimeException('Module autoload path escapes its installed package: ' . $manifest->id);
        }

        foreach ($this->mappings as $owner => $mapping) {
            $candidateNamespace = strtolower($manifest->autoloadNamespace);
            $registeredNamespace = strtolower($mapping['namespace']);
            if (str_starts_with($candidateNamespace, $registeredNamespace) || str_starts_with($registeredNamespace, $candidateNamespace)) {
                throw new \LogicException(sprintf(
                    'Module autoload namespace overlaps with %s: %s',
                    $owner,
                    $manifest->autoloadNamespace
                ));
            }
        }

        $this->mappings[$manifest->id] = [
            'namespace' => $manifest->autoloadNamespace,
            'root' => $autoloadRoot,
        ];

        if (!$this->registered) {
            spl_autoload_register([$this, 'load'], true, true);
            $this->registered = true;
        }
    }

    public function remove(string $id): void
    {
        ModuleId::assertExternal($id);
        unset($this->mappings[$id]);
        if ($this->mappings === [] && $this->registered) {
            spl_autoload_unregister([$this, 'load']);
            $this->registered = false;
        }
    }

    public function load(string $class): void
    {
        foreach ($this->mappings as $mapping) {
            if (!str_starts_with($class, $mapping['namespace'])) {
                continue;
            }

            $relative = substr($class, strlen($mapping['namespace']));
            if ($relative === '' || str_contains($relative, "\0")) {
                return;
            }

            $file = $mapping['root'] . str_replace('\\', DIRECTORY_SEPARATOR, $relative) . '.php';
            $resolved = realpath($file);
            if ($resolved === false || !is_file($resolved)) {
                return;
            }
            $resolved = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $resolved);
            if (!str_starts_with($resolved, $mapping['root'])) {
                throw new \RuntimeException('Resolved module class escapes its autoload root: ' . $class);
            }

            require_once $resolved;
            return;
        }
    }

    private function resolveModuleRoot(string $id): string
    {
        $candidate = $this->modulesRoot . $id;
        $resolved = realpath($candidate);
        if ($resolved === false || !is_dir($resolved) || is_link($candidate)) {
            throw new \RuntimeException('Installed module package directory is missing or invalid: ' . $id);
        }

        $resolved = rtrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $resolved), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        $root = realpath($this->modulesRoot);
        if ($root === false) {
            throw new \RuntimeException('Modules root does not exist.');
        }
        $root = rtrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $root), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if (!str_starts_with($resolved, $root)) {
            throw new \RuntimeException('Installed module package escapes Modules root: ' . $id);
        }

        return $resolved;
    }
}
