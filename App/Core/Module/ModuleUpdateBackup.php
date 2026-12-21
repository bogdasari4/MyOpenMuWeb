<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Module;

final class ModuleUpdateBackup
{
    private const SCHEMA = 1;

    public static function write(string $backupRoot, string $id, array $previousRecord, ModuleManifest $updatedTo): void
    {
        ModuleId::assertExternal($id);
        $payload = json_encode([
            'schema' => self::SCHEMA,
            'moduleId' => $id,
            'previousRecord' => $previousRecord,
            'updatedToManifest' => $updatedTo->toArray(),
            'createdAt' => gmdate(DATE_ATOM),
        ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL;

        if (file_put_contents($backupRoot . DIRECTORY_SEPARATOR . 'metadata.json', $payload, LOCK_EX) === false) {
            throw new \RuntimeException('Unable to write module rollback metadata: ' . $id);
        }
    }

    /** @return array{previousRecord:array{state:string,manifest:array,error:?string},updatedToManifest:array} */
    public static function read(string $backupRoot, string $id): array
    {
        ModuleId::assertExternal($id);
        if (!is_dir($backupRoot) || is_link($backupRoot)) {
            throw new \LogicException('No rollback backup exists for module: ' . $id);
        }

        $file = $backupRoot . DIRECTORY_SEPARATOR . 'metadata.json';
        $contents = @file_get_contents($file);
        if ($contents === false) {
            throw new \RuntimeException('Unable to read module rollback metadata: ' . $id);
        }
        try {
            $decoded = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new \RuntimeException('Invalid module rollback metadata JSON: ' . $id, 0, $exception);
        }

        if (!is_array($decoded)
            || ($decoded['schema'] ?? null) !== self::SCHEMA
            || ($decoded['moduleId'] ?? null) !== $id
            || !is_array($decoded['previousRecord'] ?? null)
            || !is_array($decoded['updatedToManifest'] ?? null)) {
            throw new \RuntimeException('Invalid module rollback metadata: ' . $id);
        }

        $previous = $decoded['previousRecord'];
        $state = $previous['state'] ?? null;
        $manifest = $previous['manifest'] ?? null;
        $error = $previous['error'] ?? null;
        if (!is_string($state) || !is_array($manifest) || ($error !== null && !is_string($error))) {
            throw new \RuntimeException('Invalid previous registry record in rollback metadata: ' . $id);
        }

        $previousManifest = ModuleManifest::fromArray($manifest);
        $updatedTo = ModuleManifest::fromArray($decoded['updatedToManifest']);
        if ($previousManifest->id !== $id || $updatedTo->id !== $id) {
            throw new \RuntimeException('Rollback metadata module id mismatch: ' . $id);
        }

        return [
            'previousRecord' => ['state' => $state, 'manifest' => $previousManifest->toArray(), 'error' => $error],
            'updatedToManifest' => $updatedTo->toArray(),
        ];
    }
}
