<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Registry;

use App\Core\Module\ModuleId;

final class AssetRegistry
{
    /** @var array<string, string> */
    private array $roots = [];
    /** @var array<string, string> */
    private array $owners = [];

    public function register(string $owner, string $namespace, string $root): void
    {
        RegistryOwner::assert($owner);
        ModuleId::assert($namespace);
        if (isset($this->roots[$namespace])) {
            throw new \LogicException('Duplicate asset namespace: ' . $namespace);
        }

        $resolved = realpath($root);
        if ($resolved === false || !is_dir($resolved)) {
            throw new \InvalidArgumentException('Asset root does not exist: ' . $root);
        }

        $this->roots[$namespace] = rtrim($resolved, '/\\') . DIRECTORY_SEPARATOR;
        $this->owners[$namespace] = $owner;
    }

    public function root(string $namespace): ?string
    {
        return $this->roots[$namespace] ?? null;
    }

    public function ownerOf(string $namespace): ?string
    {
        return $this->owners[$namespace] ?? null;
    }

    public function url(string $namespace, string $relativePath): string
    {
        ModuleId::assert($namespace);
        if (!isset($this->roots[$namespace])) {
            throw new \LogicException('Unknown asset namespace: ' . $namespace);
        }

        $relativePath = $this->normalizeRelativePath($relativePath);
        $segments = array_map('rawurlencode', explode('/', $relativePath));

        return '/assets/' . rawurlencode($namespace) . '/' . implode('/', $segments);
    }

    public function resolve(string $namespace, string $relativePath): ?string
    {
        ModuleId::assert($namespace);
        $root = $this->roots[$namespace] ?? null;
        if ($root === null) {
            return null;
        }

        $relativePath = $this->normalizeRelativePath($relativePath);
        $candidate = $root . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
        $resolved = realpath($candidate);
        if ($resolved === false || !is_file($resolved)) {
            return null;
        }

        $resolved = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $resolved);
        if (!str_starts_with($resolved, $root)) {
            return null;
        }

        return $resolved;
    }

    public function removeOwner(string $owner): void
    {
        foreach ($this->owners as $namespace => $registeredOwner) {
            if ($registeredOwner === $owner) {
                unset($this->owners[$namespace], $this->roots[$namespace]);
            }
        }
    }

    private function normalizeRelativePath(string $path): string
    {
        if ($path === '' || str_contains($path, "\0") || str_contains($path, '\\')) {
            throw new \InvalidArgumentException('Invalid asset path.');
        }

        $path = trim($path, '/');
        if ($path === '') {
            throw new \InvalidArgumentException('Invalid asset path.');
        }

        $segments = explode('/', $path);
        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..' || str_starts_with($segment, '.')) {
                throw new \InvalidArgumentException('Invalid asset path.');
            }
        }

        return implode('/', $segments);
    }
}
