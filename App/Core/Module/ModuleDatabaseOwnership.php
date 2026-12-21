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

final readonly class ModuleDatabaseOwnership
{
    public const DATABASE_SCHEMA = 'myopenmuweb';
    private const MARKER_SCHEMA = 1;
    private const MARKER_FILE = 'database.json';

    public function __construct(
        private ModuleStorage $storage,
        private ModuleRegistry $registry
    ) {
    }

    public function assertCanInstall(ModuleManifest $manifest): void
    {
        $this->assertAvailable($manifest->id, $manifest->databasePrefix);
    }

    public function assertCanReplace(ModuleManifest $current, ModuleManifest $candidate): void
    {
        $currentPrefix = $current->databasePrefix;
        $candidatePrefix = $candidate->databasePrefix;

        if ($currentPrefix !== null && $candidatePrefix !== $currentPrefix) {
            throw new \LogicException(sprintf(
                'Module databasePrefix is immutable once declared: %s (%s -> %s).',
                $current->id,
                $currentPrefix,
                $candidatePrefix ?? 'none'
            ));
        }

        if ($currentPrefix === null && $candidatePrefix !== null) {
            $this->assertAvailable($candidate->id, $candidatePrefix);
        }
    }

    public function assertCanRollback(ModuleManifest $current, ModuleManifest $previous): void
    {
        if ($current->databasePrefix === $previous->databasePrefix) {
            return;
        }

        if ($previous->databasePrefix === null && $current->databasePrefix !== null) {
            if ($this->marker($current->id) !== null) {
                throw new \LogicException(sprintf(
                    'Rollback is unsafe because database ownership prefix %s has already been claimed by module %s.',
                    $current->databasePrefix,
                    $current->id
                ));
            }
            return;
        }

        throw new \LogicException('Rollback would change module databasePrefix: ' . $current->id);
    }

    public function claim(ModuleManifest $manifest): void
    {
        $prefix = $manifest->databasePrefix;
        $existing = $this->marker($manifest->id);

        if ($prefix === null) {
            if ($existing !== null) {
                throw new \LogicException(sprintf(
                    'Module %s has preserved database ownership %s but its manifest no longer declares databasePrefix.',
                    $manifest->id,
                    $existing['prefix']
                ));
            }
            return;
        }

        $this->assertAvailable($manifest->id, $prefix);
        if ($existing !== null) {
            if ($existing['prefix'] !== $prefix) {
                throw new \LogicException(sprintf(
                    'Module %s preserved databasePrefix %s but manifest declares %s.',
                    $manifest->id,
                    $existing['prefix'],
                    $prefix
                ));
            }
            return;
        }

        $directory = $this->storage->dataPath($manifest->id);
        $this->storage->ensureDirectory($directory);
        $file = $directory . DIRECTORY_SEPARATOR . self::MARKER_FILE;
        $payload = json_encode(
            ['schema' => self::MARKER_SCHEMA, 'moduleId' => $manifest->id, 'prefix' => $prefix],
            JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
        ) . PHP_EOL;
        $temporary = $file . '.tmp.' . bin2hex(random_bytes(6));
        try {
            if (file_put_contents($temporary, $payload, LOCK_EX) === false) {
                throw new \RuntimeException('Unable to write module database ownership marker: ' . $manifest->id);
            }
            if (!@rename($temporary, $file)) {
                throw new \RuntimeException('Unable to replace module database ownership marker atomically: ' . $manifest->id);
            }
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }

    public function ensureSchema(Database $database): void
    {
        $database->ensureSchema(self::DATABASE_SCHEMA);
    }

    public static function tableName(?string $prefix, string $suffix): string
    {
        if ($prefix === null) {
            throw new \LogicException('Module does not declare databasePrefix.');
        }
        if (preg_match('/^[A-Z][A-Za-z0-9]{0,47}$/', $suffix) !== 1) {
            throw new \InvalidArgumentException('Invalid module database table suffix: ' . $suffix);
        }

        $table = $prefix . $suffix;
        if (strlen($table) > 63) {
            throw new \InvalidArgumentException('Module database table name exceeds PostgreSQL identifier limit: ' . $table);
        }

        return '"' . self::DATABASE_SCHEMA . '"."' . $table . '"';
    }

    /** @return list<string> */
    public function purgeStagedData(Database $database, string $moduleId, string $dataPath): array
    {
        ModuleId::assertExternal($moduleId);
        $marker = $this->markerAt($dataPath);
        if ($marker === null) {
            return [];
        }
        if ($marker['moduleId'] !== $moduleId) {
            throw new \RuntimeException('Module database ownership marker does not match staged module id: ' . $moduleId);
        }

        $prefix = $marker['prefix'];
        return $database->transaction(function () use ($database, $prefix): array {
            $tables = $database->baseTablesByPrefix(self::DATABASE_SCHEMA, $prefix);
            $database->dropTables(self::DATABASE_SCHEMA, $tables);
            return $tables;
        });
    }

    /** @return array{moduleId:string,prefix:string}|null */
    public function marker(string $moduleId): ?array
    {
        ModuleId::assertExternal($moduleId);
        return $this->markerAt($this->storage->dataPath($moduleId));
    }

    /** @return array{moduleId:string,prefix:string}|null */
    public function markerAt(string $dataPath): ?array
    {
        $file = rtrim($dataPath, '/\\') . DIRECTORY_SEPARATOR . self::MARKER_FILE;
        if (!is_file($file)) {
            return null;
        }
        $contents = file_get_contents($file);
        if ($contents === false) {
            throw new \RuntimeException('Unable to read module database ownership marker: ' . $file);
        }
        try {
            $decoded = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new \RuntimeException('Invalid module database ownership marker JSON: ' . $file, 0, $exception);
        }
        if (!is_array($decoded) || ($decoded['schema'] ?? null) !== self::MARKER_SCHEMA
            || !is_string($decoded['moduleId'] ?? null) || !is_string($decoded['prefix'] ?? null)) {
            throw new \RuntimeException('Unsupported or invalid module database ownership marker: ' . $file);
        }
        ModuleId::assertExternal($decoded['moduleId']);
        ModuleManifest::assertDatabasePrefix($decoded['prefix']);
        return ['moduleId' => $decoded['moduleId'], 'prefix' => $decoded['prefix']];
    }

    private function assertAvailable(string $moduleId, ?string $prefix): void
    {
        $ownMarker = $this->marker($moduleId);
        if ($prefix === null) {
            if ($ownMarker !== null) {
                throw new \LogicException(sprintf(
                    'Module %s has preserved databasePrefix %s and must declare the same prefix when reinstalled.',
                    $moduleId,
                    $ownMarker['prefix']
                ));
            }
            return;
        }
        if ($ownMarker !== null && $ownMarker['prefix'] !== $prefix) {
            throw new \LogicException(sprintf(
                'Module %s has preserved databasePrefix %s; candidate declares %s.',
                $moduleId,
                $ownMarker['prefix'],
                $prefix
            ));
        }

        foreach ($this->registry->all() as $otherId => $record) {
            if ($otherId === $moduleId) {
                continue;
            }
            $otherPrefix = ModuleManifest::fromArray($record['manifest'])->databasePrefix;
            if ($otherPrefix !== null && self::prefixesOverlap($prefix, $otherPrefix)) {
                throw new \LogicException(sprintf(
                    'Module databasePrefix %s conflicts with installed module %s prefix %s.',
                    $prefix,
                    $otherId,
                    $otherPrefix
                ));
            }
        }

        $root = $this->storage->dataRoot();
        if (!is_dir($root)) {
            return;
        }
        foreach (new \FilesystemIterator($root, \FilesystemIterator::SKIP_DOTS) as $entry) {
            if (!$entry->isDir() || $entry->isLink()) {
                continue;
            }
            $otherId = $entry->getFilename();
            if ($otherId === $moduleId || in_array($otherId, ['Staging', 'Backups'], true)) {
                continue;
            }
            try {
                ModuleId::assertExternal($otherId);
            } catch (\InvalidArgumentException) {
                continue;
            }
            $marker = $this->markerAt($entry->getPathname());
            if ($marker !== null && $marker['moduleId'] !== $otherId) {
                throw new \RuntimeException('Module database ownership marker directory does not match module id: ' . $otherId);
            }
            if ($marker !== null && self::prefixesOverlap($prefix, $marker['prefix'])) {
                throw new \LogicException(sprintf(
                    'Module databasePrefix %s conflicts with preserved module %s prefix %s.',
                    $prefix,
                    $marker['moduleId'],
                    $marker['prefix']
                ));
            }
        }
    }

    private static function prefixesOverlap(string $left, string $right): bool
    {
        $left = strtolower($left);
        $right = strtolower($right);
        return str_starts_with($left, $right) || str_starts_with($right, $left);
    }
}
