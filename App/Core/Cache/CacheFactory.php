<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Cache;

use App\Core\Config\ConfigRepository;
use App\Core\Paths;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;

final class CacheFactory
{
    private readonly int $defaultLifetime;

    public function __construct(
        private readonly Paths $paths,
        ConfigRepository $config
    ) {
        $cache = $config->get('cache');
        $lifetime = $cache['defaultLifetime'] ?? null;
        if (!is_int($lifetime) || $lifetime < 0) {
            throw new \RuntimeException('Cache defaultLifetime must be a non-negative integer.');
        }
        $this->defaultLifetime = $lifetime;
    }

    public function create(array $config): CacheStore
    {
        if (!isset($config['cache']) || !is_array($config['cache'])) {
            throw new \InvalidArgumentException('Cache configuration is required.');
        }

        $cache = $config['cache'];
        if (!isset($cache['setName']) || !is_string($cache['setName']) || trim($cache['setName']) === '') {
            throw new \InvalidArgumentException('Cache setName is required.');
        }

        $cache['setName'] = trim($cache['setName']);
        $cache['subdir'] = isset($cache['subdir']) && $cache['subdir'] !== '' ? (string) $cache['subdir'] : '';
        $cache['lifetime'] = isset($cache['lifetime']) ? max(0, (int) $cache['lifetime']) : $this->defaultLifetime;

        $normalized = $config;
        $normalized['cache'] = $cache;

        return new CacheStore(
            new FilesystemAdapter($cache['subdir'], $cache['lifetime'], $this->paths->cache()),
            $normalized
        );
    }

    public function prune(): bool
    {
        return $this->forEachNamespace(static fn(FilesystemAdapter $adapter): bool => $adapter->prune());
    }

    public function clear(): bool
    {
        return $this->forEachNamespace(static fn(FilesystemAdapter $adapter): bool => $adapter->clear());
    }

    private function forEachNamespace(callable $operation): bool
    {
        $success = true;
        foreach ($this->namespaces() as $namespace) {
            $adapter = new FilesystemAdapter($namespace, $this->defaultLifetime, $this->paths->cache());
            $success = $operation($adapter) && $success;
        }
        return $success;
    }

    /** @return list<string> */
    private function namespaces(): array
    {
        $namespaces = ['' => true];
        $root = $this->paths->cache();
        $entries = is_dir($root) ? scandir($root) : false;
        if (!is_array($entries)) {
            return [''];
        }

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..' || $entry === '@') {
                continue;
            }
            if (is_dir($root . $entry)) {
                $namespaces[$entry] = true;
            }
        }

        return array_keys($namespaces);
    }
}
