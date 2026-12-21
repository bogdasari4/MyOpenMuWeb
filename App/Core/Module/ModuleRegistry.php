<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Module;

final class ModuleRegistry
{
    public const SCHEMA = 1;
    public const STATE_INSTALLED = 'installed';
    public const STATE_ENABLED = 'enabled';
    public const STATE_DISABLED = 'disabled';
    public const STATE_INCOMPATIBLE = 'incompatible';
    public const STATE_BROKEN = 'broken';

    private const STATES = [
        self::STATE_INSTALLED,
        self::STATE_ENABLED,
        self::STATE_DISABLED,
        self::STATE_INCOMPATIBLE,
        self::STATE_BROKEN,
    ];

    public function __construct(
        private readonly string $registryFile,
        private readonly int $coreApi
    ) {
        if ($this->coreApi < 1) {
            throw new \InvalidArgumentException('Core module API version must be positive.');
        }
    }

    public function recordInstalled(ModuleManifest $manifest): array
    {
        $state = $manifest->isCompatibleWithCoreApi($this->coreApi)
            ? self::STATE_INSTALLED
            : self::STATE_INCOMPATIBLE;
        $error = $state === self::STATE_INCOMPATIBLE
            ? sprintf('Module requires CORE_MODULE_API %d; current version is %d.', $manifest->coreApi, $this->coreApi)
            : null;

        $record = $this->makeRecord($manifest, $state, $error);
        $this->mutate(function (array &$modules) use ($manifest, $record): void {
            if (isset($modules[$manifest->id])) {
                throw new \LogicException('Module is already registered as installed: ' . $manifest->id);
            }
            $modules[$manifest->id] = $record;
        });

        return $record;
    }

    public function replace(ModuleManifest $manifest, string $state, ?string $error = null): array
    {
        self::assertState($state);
        if ($manifest->isCompatibleWithCoreApi($this->coreApi)) {
            if ($state === self::STATE_INCOMPATIBLE) {
                throw new \LogicException('Compatible module cannot be stored as incompatible: ' . $manifest->id);
            }
        } else {
            $state = self::STATE_INCOMPATIBLE;
            $error = sprintf('Module requires CORE_MODULE_API %d; current version is %d.', $manifest->coreApi, $this->coreApi);
        }
        if ($state === self::STATE_BROKEN && ($error === null || trim($error) === '')) {
            throw new \InvalidArgumentException('Broken module error cannot be empty.');
        }
        if ($state !== self::STATE_BROKEN && $state !== self::STATE_INCOMPATIBLE) {
            $error = null;
        }

        $record = $this->makeRecord($manifest, $state, $error);
        $this->mutate(function (array &$modules) use ($manifest, $record): void {
            if (!isset($modules[$manifest->id])) {
                throw new \LogicException('Unknown installed module: ' . $manifest->id);
            }
            $modules[$manifest->id] = $record;
        });

        return $record;
    }

    public function markEnabled(string $id): array
    {
        return $this->transition($id, [self::STATE_INSTALLED, self::STATE_DISABLED], self::STATE_ENABLED, null);
    }

    public function markDisabled(string $id): array
    {
        return $this->transition($id, [self::STATE_ENABLED], self::STATE_DISABLED, null);
    }

    public function markBroken(string $id, string $error): array
    {
        ModuleId::assert($id);
        if (trim($error) === '') {
            throw new \InvalidArgumentException('Broken module error cannot be empty.');
        }

        $updated = null;
        $this->mutate(function (array &$modules) use ($id, $error, &$updated): void {
            if (!isset($modules[$id])) {
                throw new \LogicException('Unknown installed module: ' . $id);
            }
            $modules[$id]['state'] = self::STATE_BROKEN;
            $modules[$id]['error'] = $error;
            $updated = $modules[$id];
        });

        return $updated;
    }

    public function remove(string $id): void
    {
        ModuleId::assert($id);
        $this->mutate(function (array &$modules) use ($id): void {
            if (!isset($modules[$id])) {
                throw new \LogicException('Unknown installed module: ' . $id);
            }
            unset($modules[$id]);
        });
    }

    public function get(string $id): ?array
    {
        ModuleId::assert($id);
        $modules = $this->load();
        return $modules[$id] ?? null;
    }

    public function manifest(string $id): ?ModuleManifest
    {
        $record = $this->get($id);
        return $record === null ? null : ModuleManifest::fromArray($record['manifest']);
    }

    /** @return array<string, array{state:string,manifest:array,error:?string}> */
    public function all(): array
    {
        return $this->load();
    }

    public function canBoot(string $id): bool
    {
        $record = $this->get($id);
        if ($record === null || $record['state'] !== self::STATE_ENABLED) {
            return false;
        }

        return ModuleManifest::fromArray($record['manifest'])->isCompatibleWithCoreApi($this->coreApi);
    }

    private function transition(string $id, array $allowedStates, string $targetState, ?string $error): array
    {
        ModuleId::assert($id);
        self::assertState($targetState);
        $updated = null;

        $this->mutate(function (array &$modules) use ($id, $allowedStates, $targetState, $error, &$updated): void {
            if (!isset($modules[$id])) {
                throw new \LogicException('Unknown installed module: ' . $id);
            }
            if (!in_array($modules[$id]['state'], $allowedStates, true)) {
                throw new \LogicException(sprintf(
                    'Module %s cannot transition from %s to %s.',
                    $id,
                    $modules[$id]['state'],
                    $targetState
                ));
            }
            $manifest = ModuleManifest::fromArray($modules[$id]['manifest']);
            if (!$manifest->isCompatibleWithCoreApi($this->coreApi)) {
                throw new \LogicException('Incompatible module cannot transition to runtime state: ' . $id);
            }
            $modules[$id]['state'] = $targetState;
            $modules[$id]['error'] = $error;
            $updated = $modules[$id];
        });

        return $updated;
    }

    private function makeRecord(ModuleManifest $manifest, string $state, ?string $error): array
    {
        self::assertState($state);
        return [
            'state' => $state,
            'manifest' => $manifest->toArray(),
            'error' => $error,
        ];
    }

    /** @return array<string, array{state:string,manifest:array,error:?string}> */
    private function load(): array
    {
        if (!is_file($this->registryFile)) {
            return [];
        }

        $contents = file_get_contents($this->registryFile);
        if ($contents === false) {
            throw new \RuntimeException('Unable to read module registry: ' . $this->registryFile);
        }

        try {
            $decoded = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new \RuntimeException('Invalid module registry JSON: ' . $exception->getMessage(), 0, $exception);
        }

        if (!is_array($decoded) || ($decoded['schema'] ?? null) !== self::SCHEMA || !isset($decoded['modules']) || !is_array($decoded['modules'])) {
            throw new \RuntimeException('Unsupported or invalid module registry schema.');
        }

        $modules = [];
        foreach ($decoded['modules'] as $id => $record) {
            if (!is_string($id) || !is_array($record)) {
                throw new \RuntimeException('Invalid module registry record.');
            }
            ModuleId::assert($id);
            $state = $record['state'] ?? null;
            $manifestData = $record['manifest'] ?? null;
            $error = $record['error'] ?? null;
            if (!is_string($state) || !is_array($manifestData) || ($error !== null && !is_string($error))) {
                throw new \RuntimeException('Invalid module registry record for: ' . $id);
            }
            self::assertState($state);
            $manifest = ModuleManifest::fromArray($manifestData);
            if ($manifest->id !== $id) {
                throw new \RuntimeException('Module registry key does not match manifest id: ' . $id);
            }
            if (!$manifest->isCompatibleWithCoreApi($this->coreApi)) {
                $state = self::STATE_INCOMPATIBLE;
                $error = sprintf(
                    'Module requires CORE_MODULE_API %d; current version is %d.',
                    $manifest->coreApi,
                    $this->coreApi
                );
            }
            if ($state === self::STATE_BROKEN && ($error === null || trim($error) === '')) {
                throw new \RuntimeException('Broken module registry record requires an error: ' . $id);
            }

            $modules[$id] = [
                'state' => $state,
                'manifest' => $manifest->toArray(),
                'error' => $error,
            ];
        }

        ksort($modules);
        return $modules;
    }

    private function mutate(callable $mutation): void
    {
        $directory = dirname($this->registryFile);
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new \RuntimeException('Unable to create module registry directory: ' . $directory);
        }

        $lockPath = $this->registryFile . '.lock';
        $lock = fopen($lockPath, 'c');
        if ($lock === false) {
            throw new \RuntimeException('Unable to open module registry lock file.');
        }

        try {
            if (!flock($lock, LOCK_EX)) {
                throw new \RuntimeException('Unable to lock module registry.');
            }

            $modules = $this->load();
            $mutation($modules);
            ksort($modules);
            $this->write($modules);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function write(array $modules): void
    {
        $payload = json_encode(
            ['schema' => self::SCHEMA, 'modules' => $modules],
            JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        ) . PHP_EOL;

        $temporary = $this->registryFile . '.tmp.' . bin2hex(random_bytes(6));
        try {
            if (file_put_contents($temporary, $payload, LOCK_EX) === false) {
                throw new \RuntimeException('Unable to write temporary module registry.');
            }
            if (!@rename($temporary, $this->registryFile)) {
                throw new \RuntimeException('Unable to replace module registry atomically.');
            }
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }

    private static function assertState(string $state): void
    {
        if (!in_array($state, self::STATES, true)) {
            throw new \InvalidArgumentException('Invalid module state: ' . $state);
        }
    }
}
