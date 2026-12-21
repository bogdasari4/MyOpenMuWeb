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

final class ConfigRegistry
{
    private const SCHEMA = 1;

    /** @var array<string, array> */
    private array $defaults = [];
    /** @var array<string, array> */
    private array $overrides = [];
    /** @var array<string, string> */
    private array $owners = [];
    private string $moduleDataRoot;

    public function __construct(string $moduleDataRoot)
    {
        $this->moduleDataRoot = rtrim($moduleDataRoot, '/\\') . DIRECTORY_SEPARATOR;
    }

    public function register(string $owner, string $namespace, array $defaults): void
    {
        RegistryOwner::assert($owner);
        ModuleId::assertExternal($namespace);
        if (isset($this->defaults[$namespace])) {
            throw new \LogicException('Duplicate config namespace: ' . $namespace);
        }

        $this->assertJsonValue($defaults, 'defaults');
        $overrides = $this->loadOverrides($namespace);
        $this->assertOverrides($defaults, $overrides, '');

        $this->defaults[$namespace] = $defaults;
        $this->overrides[$namespace] = $overrides;
        $this->owners[$namespace] = $owner;
    }

    public function get(string $namespace): array
    {
        if (!isset($this->defaults[$namespace])) {
            throw new \LogicException('Unknown config namespace: ' . $namespace);
        }

        return $this->merge($this->defaults[$namespace], $this->overrides[$namespace]);
    }

    public function save(string $namespace, array $overrides): array
    {
        if (!isset($this->defaults[$namespace])) {
            throw new \LogicException('Unknown config namespace: ' . $namespace);
        }

        $this->assertJsonValue($overrides, 'overrides');
        $this->assertOverrides($this->defaults[$namespace], $overrides, '');
        $this->writeOverrides($namespace, $overrides);
        $this->overrides[$namespace] = $overrides;

        return $this->get($namespace);
    }

    public function ownerOf(string $namespace): ?string
    {
        return $this->owners[$namespace] ?? null;
    }

    public function removeOwner(string $owner): void
    {
        foreach ($this->owners as $namespace => $registeredOwner) {
            if ($registeredOwner === $owner) {
                unset($this->owners[$namespace], $this->defaults[$namespace], $this->overrides[$namespace]);
            }
        }
    }

    private function loadOverrides(string $namespace): array
    {
        $file = $this->file($namespace);
        if (!is_file($file)) {
            return [];
        }

        $contents = file_get_contents($file);
        if ($contents === false) {
            throw new \RuntimeException('Unable to read module config: ' . $namespace);
        }

        try {
            $decoded = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new \RuntimeException('Invalid module config JSON: ' . $namespace, 0, $exception);
        }

        if (!is_array($decoded) || ($decoded['schema'] ?? null) !== self::SCHEMA || !is_array($decoded['overrides'] ?? null)) {
            throw new \RuntimeException('Unsupported or invalid module config schema: ' . $namespace);
        }

        return $decoded['overrides'];
    }

    private function writeOverrides(string $namespace, array $overrides): void
    {
        $file = $this->file($namespace);
        $directory = dirname($file);
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new \RuntimeException('Unable to create module config directory: ' . $namespace);
        }

        $payload = json_encode(
            ['schema' => self::SCHEMA, 'overrides' => $overrides],
            JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        ) . PHP_EOL;
        $temporary = $file . '.tmp.' . bin2hex(random_bytes(6));

        try {
            if (file_put_contents($temporary, $payload, LOCK_EX) === false || !@rename($temporary, $file)) {
                throw new \RuntimeException('Unable to replace module config atomically: ' . $namespace);
            }
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }

    private function file(string $namespace): string
    {
        ModuleId::assertExternal($namespace);
        return $this->moduleDataRoot . $namespace . DIRECTORY_SEPARATOR . 'config.json';
    }

    private function merge(array $defaults, array $overrides): array
    {
        foreach ($overrides as $key => $value) {
            if (is_array($value) && isset($defaults[$key]) && is_array($defaults[$key])) {
                $defaults[$key] = $this->merge($defaults[$key], $value);
            } else {
                $defaults[$key] = $value;
            }
        }
        return $defaults;
    }

    private function assertOverrides(array $defaults, array $overrides, string $prefix): void
    {
        foreach ($overrides as $key => $value) {
            if (!array_key_exists($key, $defaults)) {
                throw new \InvalidArgumentException('Unknown module config key: ' . $prefix . (string) $key);
            }

            $path = $prefix . (string) $key;
            $default = $defaults[$key];
            if (is_array($default)) {
                if (!is_array($value)) {
                    throw new \InvalidArgumentException('Module config type mismatch: ' . $path);
                }
                $this->assertOverrides($default, $value, $path . '.');
                continue;
            }

            if (is_array($value) || ($default !== null && $value !== null && get_debug_type($default) !== get_debug_type($value))) {
                throw new \InvalidArgumentException('Module config type mismatch: ' . $path);
            }
        }
    }

    private function assertJsonValue(mixed $value, string $path): void
    {
        if (is_array($value)) {
            foreach ($value as $key => $child) {
                if (!is_int($key) && !is_string($key)) {
                    throw new \InvalidArgumentException('Module config contains an invalid key at ' . $path);
                }
                $this->assertJsonValue($child, $path . '.' . (string) $key);
            }
            return;
        }

        if (!is_null($value) && !is_bool($value) && !is_int($value) && !is_float($value) && !is_string($value)) {
            throw new \InvalidArgumentException('Module config contains a non-JSON value at ' . $path);
        }
    }
}
