<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Module;

final readonly class ModuleManifest
{
    public function __construct(
        public string $id,
        public string $name,
        public string $version,
        public int $coreApi,
        public string $entryClass,
        public string $autoloadNamespace,
        public string $autoloadPath,
        public array $dependencies,
        public array $optionalDependencies,
        public array $migrations,
        public ?string $databasePrefix
    ) {
        ModuleId::assertExternal($this->id);
        self::assertNonEmpty($this->name, 'Module name');
        self::assertVersion($this->version);
        if ($this->coreApi < 1) {
            throw new \InvalidArgumentException('Module coreApi must be a positive integer.');
        }
        self::assertClassName($this->entryClass, 'Module entry class');
        self::assertNamespacePrefix($this->autoloadNamespace);
        self::assertExternalNamespace($this->autoloadNamespace);
        self::assertClassInNamespace($this->entryClass, $this->autoloadNamespace, 'Module entry class');
        self::assertRelativePath($this->autoloadPath, 'Module autoload path');

        $this->validateDependencies($this->dependencies, 'dependencies');
        $this->validateDependencies($this->optionalDependencies, 'optionalDependencies');

        $overlap = array_intersect_key($this->dependencies, $this->optionalDependencies);
        if ($overlap !== []) {
            throw new \InvalidArgumentException('A module dependency cannot be both required and optional: ' . array_key_first($overlap));
        }

        if ($this->databasePrefix !== null) {
            self::assertDatabasePrefix($this->databasePrefix);
        }

        foreach ($this->migrations as $migrationId => $class) {
            if (!is_string($migrationId) || !is_string($class)) {
                throw new \InvalidArgumentException('Module migrations must be an object of migration-id => class strings.');
            }
            self::assertMigrationId($migrationId);
            self::assertClassName($class, 'Module migration class');
            self::assertClassInNamespace($class, $this->autoloadNamespace, 'Module migration class');
        }
    }

    public static function fromFile(string $manifestFile): self
    {
        $contents = @file_get_contents($manifestFile);
        if ($contents === false) {
            throw new \RuntimeException('Unable to read module manifest: ' . $manifestFile);
        }

        try {
            $decoded = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new \InvalidArgumentException('Invalid module manifest JSON: ' . $exception->getMessage(), 0, $exception);
        }

        if (!is_array($decoded)) {
            throw new \InvalidArgumentException('Module manifest must contain a JSON object.');
        }

        return self::fromArray($decoded);
    }

    public static function fromArray(array $data): self
    {
        $required = ['id', 'name', 'version', 'coreApi', 'entry', 'autoload'];
        foreach ($required as $field) {
            if (!array_key_exists($field, $data)) {
                throw new \InvalidArgumentException('Missing module manifest field: ' . $field);
            }
        }

        if (!is_string($data['id']) || !is_string($data['name']) || !is_string($data['version']) || !is_int($data['coreApi']) || !is_string($data['entry'])) {
            throw new \InvalidArgumentException('Module manifest scalar fields have invalid types.');
        }
        if (!is_array($data['autoload'])) {
            throw new \InvalidArgumentException('Module manifest autoload must be an object.');
        }

        $namespace = $data['autoload']['namespace'] ?? null;
        $path = $data['autoload']['path'] ?? null;
        if (!is_string($namespace) || !is_string($path)) {
            throw new \InvalidArgumentException('Module manifest autoload requires namespace and path strings.');
        }

        $dependencies = $data['dependencies'] ?? [];
        $optionalDependencies = $data['optionalDependencies'] ?? [];
        $migrations = $data['migrations'] ?? [];
        $databasePrefix = $data['databasePrefix'] ?? null;
        if (!is_array($dependencies) || !is_array($optionalDependencies) || !is_array($migrations)) {
            throw new \InvalidArgumentException('Module dependencies, optionalDependencies, and migrations must be JSON objects.');
        }
        if ($databasePrefix !== null && !is_string($databasePrefix)) {
            throw new \InvalidArgumentException('Module databasePrefix must be a string when declared.');
        }

        return new self(
            $data['id'],
            $data['name'],
            $data['version'],
            $data['coreApi'],
            $data['entry'],
            $namespace,
            $path,
            $dependencies,
            $optionalDependencies,
            $migrations,
            $databasePrefix
        );
    }

    public function isCompatibleWithCoreApi(int $coreApi): bool
    {
        return $this->coreApi === $coreApi;
    }

    public function toArray(): array
    {
        $data = [
            'id' => $this->id,
            'name' => $this->name,
            'version' => $this->version,
            'coreApi' => $this->coreApi,
            'entry' => $this->entryClass,
            'autoload' => [
                'namespace' => $this->autoloadNamespace,
                'path' => $this->autoloadPath,
            ],
            'dependencies' => $this->dependencies,
            'optionalDependencies' => $this->optionalDependencies,
            'migrations' => $this->migrations,
        ];
        if ($this->databasePrefix !== null) {
            $data['databasePrefix'] = $this->databasePrefix;
        }
        return $data;
    }

    public static function assertDatabasePrefix(string $prefix): void
    {
        if (preg_match('/^[A-Z][A-Za-z0-9]{0,31}$/', $prefix) !== 1) {
            throw new \InvalidArgumentException('Invalid module databasePrefix: ' . $prefix);
        }
        $core = 'Core';
        $left = strtolower($prefix);
        $right = strtolower($core);
        if (str_starts_with($left, $right) || str_starts_with($right, $left)) {
            throw new \InvalidArgumentException('Module databasePrefix conflicts with reserved Core prefix: ' . $prefix);
        }
    }

    public static function assertMigrationId(string $id): void
    {
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,127}$/', $id) !== 1) {
            throw new \InvalidArgumentException('Invalid module migration id: ' . $id);
        }
    }

    private function validateDependencies(array $dependencies, string $field): void
    {
        foreach ($dependencies as $dependencyId => $constraint) {
            if (!is_string($dependencyId) || !is_string($constraint)) {
                throw new \InvalidArgumentException(sprintf('Module %s must be an object of module-id => version-constraint strings.', $field));
            }
            ModuleId::assertExternal($dependencyId);
            if ($dependencyId === $this->id) {
                throw new \InvalidArgumentException('Module cannot depend on itself: ' . $this->id);
            }
            VersionConstraint::assert($constraint);
        }
    }

    private static function assertVersion(string $version): void
    {
        if (preg_match('/^(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)(?:-[0-9A-Za-z.-]+)?(?:\+[0-9A-Za-z.-]+)?$/', $version) !== 1) {
            throw new \InvalidArgumentException('Invalid module semantic version: ' . $version);
        }
    }

    private static function assertClassName(string $class, string $label): void
    {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*(?:\\\\[A-Za-z_][A-Za-z0-9_]*)+$/', $class) !== 1) {
            throw new \InvalidArgumentException($label . ' is invalid: ' . $class);
        }
    }

    private static function assertNamespacePrefix(string $namespace): void
    {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*(?:\\\\[A-Za-z_][A-Za-z0-9_]*)*\\\\$/', $namespace) !== 1) {
            throw new \InvalidArgumentException('Module autoload namespace must be a valid namespace prefix ending with \\: ' . $namespace);
        }
    }

    private static function assertExternalNamespace(string $namespace): void
    {
        $normalized = strtolower($namespace);
        foreach (['app\\', 'composer\\', 'phpmailer\\', 'psr\\', 'symfony\\', 'twig\\'] as $reserved) {
            if (str_starts_with($normalized, $reserved)) {
                throw new \InvalidArgumentException('Module autoload namespace is reserved by Core/runtime: ' . $namespace);
            }
        }
    }

    private static function assertClassInNamespace(string $class, string $namespace, string $label): void
    {
        if (!str_starts_with($class . '\\', $namespace)) {
            throw new \InvalidArgumentException($label . ' must belong to the declared autoload namespace with matching case: ' . $class);
        }
    }

    private static function assertRelativePath(string $path, string $label): void
    {
        $normalized = str_replace('\\', '/', trim($path));
        if ($normalized === '' || str_starts_with($normalized, '/') || preg_match('/^[A-Za-z]:\//', $normalized) === 1) {
            throw new \InvalidArgumentException($label . ' must be a non-empty relative path.');
        }

        foreach (explode('/', $normalized) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                throw new \InvalidArgumentException($label . ' contains an unsafe path segment.');
            }
        }
    }

    private static function assertNonEmpty(string $value, string $label): void
    {
        if (trim($value) === '') {
            throw new \InvalidArgumentException($label . ' cannot be empty.');
        }
    }
}
