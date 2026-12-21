<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Config;

use App\Core\Paths;

final class ConfigRepository
{
    private array $cache = [];

    public function __construct(private readonly Paths $paths)
    {
    }

    public function exists(string $name): bool
    {
        $this->assertName($name);
        return is_file($this->file($name));
    }

    public function get(string $name): array
    {
        $this->assertName($name);
        if (array_key_exists($name, $this->cache)) {
            return $this->cache[$name];
        }

        $file = $this->file($name);
        if (!is_file($file)) {
            throw new \RuntimeException(sprintf('Cannot find %s configuration file.', $name));
        }

        $contents = file_get_contents($file);
        if ($contents === false || trim($contents) === '') {
            throw new \RuntimeException(sprintf('Unable to read %s configuration file.', $name));
        }

        try {
            $decoded = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new \RuntimeException(sprintf('Unable to decode %s configuration file.', $name), 0, $exception);
        }

        if (!is_array($decoded)) {
            throw new \RuntimeException(sprintf('Configuration %s must contain a JSON object or array.', $name));
        }

        return $this->cache[$name] = $decoded;
    }

    public function save(string $name, array $data, int $mode = 0640): void
    {
        $this->assertName($name);
        if ($mode < 0600 || $mode > 0777) {
            throw new \InvalidArgumentException('Invalid configuration file mode.');
        }

        $file = $this->file($name);
        $directory = dirname($file);
        if (!is_dir($directory) || !is_writable($directory)) {
            throw new \RuntimeException('Configuration directory is not writable.');
        }

        try {
            $payload = json_encode(
                $data,
                JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
            ) . PHP_EOL;
        } catch (\JsonException $exception) {
            throw new \InvalidArgumentException('Configuration contains a non-JSON value.', 0, $exception);
        }

        $temporary = $file . '.tmp.' . bin2hex(random_bytes(6));
        try {
            if (file_put_contents($temporary, $payload, LOCK_EX) === false) {
                throw new \RuntimeException('Unable to write temporary configuration file.');
            }
            @chmod($temporary, $mode);
            if (!@rename($temporary, $file)) {
                throw new \RuntimeException('Unable to replace configuration atomically.');
            }
            @chmod($file, $mode);
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }

        $this->cache[$name] = $data;
    }

    private function file(string $name): string
    {
        return $name === 'runtime' ? $this->paths->runtimeFile() : $this->paths->configFile($name);
    }

    private function assertName(string $name): void
    {
        if (preg_match('/^[a-z][a-z0-9._-]*$/i', $name) !== 1) {
            throw new \InvalidArgumentException('Invalid configuration name.');
        }
    }
}
