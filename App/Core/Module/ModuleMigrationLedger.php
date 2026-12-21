<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Module;

final class ModuleMigrationLedger
{
    public const SCHEMA = 1;
    public const STATE_RUNNING = 'running';
    public const STATE_APPLIED = 'applied';
    public const STATE_FAILED = 'failed';

    public function __construct(private readonly string $moduleDataRoot)
    {
    }

    public function dataPath(string $moduleId): string
    {
        ModuleId::assertExternal($moduleId);
        return rtrim($this->moduleDataRoot, '/\\') . DIRECTORY_SEPARATOR . $moduleId . DIRECTORY_SEPARATOR;
    }

    public function state(string $moduleId, string $migrationId): ?string
    {
        $records = $this->load($moduleId);
        return $records[$migrationId]['state'] ?? null;
    }

    public function begin(string $moduleId, string $migrationId): void
    {
        $this->mutate($moduleId, function (array &$records) use ($migrationId): void {
            if (isset($records[$migrationId])) {
                throw new \LogicException('Module migration already has ledger state: ' . $migrationId);
            }
            $records[$migrationId] = [
                'state' => self::STATE_RUNNING,
                'error' => null,
                'updatedAt' => gmdate(DATE_ATOM),
            ];
        });
    }

    public function complete(string $moduleId, string $migrationId): void
    {
        $this->mutate($moduleId, function (array &$records) use ($migrationId): void {
            if (($records[$migrationId]['state'] ?? null) !== self::STATE_RUNNING) {
                throw new \LogicException('Module migration is not running: ' . $migrationId);
            }
            $records[$migrationId] = [
                'state' => self::STATE_APPLIED,
                'error' => null,
                'updatedAt' => gmdate(DATE_ATOM),
            ];
        });
    }

    public function fail(string $moduleId, string $migrationId, string $error): void
    {
        if (trim($error) === '') {
            $error = 'Unknown migration failure.';
        }
        $this->mutate($moduleId, function (array &$records) use ($migrationId, $error): void {
            if (($records[$migrationId]['state'] ?? null) !== self::STATE_RUNNING) {
                throw new \LogicException('Module migration is not running: ' . $migrationId);
            }
            $records[$migrationId] = [
                'state' => self::STATE_FAILED,
                'error' => $error,
                'updatedAt' => gmdate(DATE_ATOM),
            ];
        });
    }

    /** @return array<string, array{state:string,error:?string,updatedAt:string}> */
    public function all(string $moduleId): array
    {
        return $this->load($moduleId);
    }

    /** @return array<string, array{state:string,error:?string,updatedAt:string}> */
    private function load(string $moduleId): array
    {
        ModuleId::assertExternal($moduleId);
        $file = $this->file($moduleId);
        if (!is_file($file)) {
            return [];
        }

        $contents = file_get_contents($file);
        if ($contents === false) {
            throw new \RuntimeException('Unable to read module migration ledger: ' . $moduleId);
        }
        try {
            $decoded = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new \RuntimeException('Invalid module migration ledger JSON: ' . $moduleId, 0, $exception);
        }
        if (!is_array($decoded) || ($decoded['schema'] ?? null) !== self::SCHEMA || !isset($decoded['migrations']) || !is_array($decoded['migrations'])) {
            throw new \RuntimeException('Unsupported or invalid module migration ledger: ' . $moduleId);
        }

        $records = [];
        foreach ($decoded['migrations'] as $id => $record) {
            ModuleManifest::assertMigrationId((string) $id);
            if (!is_array($record)) {
                throw new \RuntimeException('Invalid module migration ledger record: ' . $id);
            }
            $state = $record['state'] ?? null;
            $error = $record['error'] ?? null;
            $updatedAt = $record['updatedAt'] ?? null;
            if (!in_array($state, [self::STATE_RUNNING, self::STATE_APPLIED, self::STATE_FAILED], true)
                || ($error !== null && !is_string($error)) || !is_string($updatedAt)) {
                throw new \RuntimeException('Invalid module migration ledger record: ' . $id);
            }
            $records[$id] = ['state' => $state, 'error' => $error, 'updatedAt' => $updatedAt];
        }
        ksort($records);
        return $records;
    }

    private function mutate(string $moduleId, callable $mutation): void
    {
        ModuleId::assertExternal($moduleId);
        $directory = dirname($this->file($moduleId));
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new \RuntimeException('Unable to create module migration data directory: ' . $moduleId);
        }

        $lock = fopen($this->file($moduleId) . '.lock', 'c');
        if ($lock === false) {
            throw new \RuntimeException('Unable to open module migration ledger lock: ' . $moduleId);
        }

        try {
            if (!flock($lock, LOCK_EX)) {
                throw new \RuntimeException('Unable to lock module migration ledger: ' . $moduleId);
            }
            $records = $this->load($moduleId);
            $mutation($records);
            ksort($records);
            $this->write($moduleId, $records);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function write(string $moduleId, array $records): void
    {
        $file = $this->file($moduleId);
        $payload = json_encode(
            ['schema' => self::SCHEMA, 'migrations' => $records],
            JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        ) . PHP_EOL;
        $temporary = $file . '.tmp.' . bin2hex(random_bytes(6));
        try {
            if (file_put_contents($temporary, $payload, LOCK_EX) === false || !@rename($temporary, $file)) {
                throw new \RuntimeException('Unable to replace module migration ledger atomically: ' . $moduleId);
            }
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }

    private function file(string $moduleId): string
    {
        return $this->dataPath($moduleId) . 'migrations.json';
    }
}
