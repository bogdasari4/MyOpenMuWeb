<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Template;

use App\Core\Registry\RegistryOwner;
use Twig\Loader\FilesystemLoader;

final class TemplateRegistry
{
    /** @var array<string, list<string>> */
    private array $namespaces = [];
    /** @var array<string, string> */
    private array $owners = [];

    public function __construct(private readonly ?string $themeRoot = null)
    {
        if ($themeRoot !== null && !is_dir($themeRoot)) {
            throw new \InvalidArgumentException('Theme template root does not exist: ' . $themeRoot);
        }
    }

    public function register(string $owner, string $namespace, string $path, bool $prepend = false): void
    {
        RegistryOwner::assert($owner);
        $namespace = trim($namespace);
        if ($namespace === '') {
            throw new \InvalidArgumentException('Template namespace cannot be empty.');
        }
        if (!is_dir($path)) {
            throw new \InvalidArgumentException('Template path does not exist: ' . $path);
        }
        if (isset($this->owners[$namespace]) && $this->owners[$namespace] !== $owner) {
            throw new \LogicException(sprintf(
                'Template namespace %s is owned by %s.',
                $namespace,
                $this->owners[$namespace]
            ));
        }

        $path = rtrim($path, '/\\') . DIRECTORY_SEPARATOR;
        $registered = $this->namespaces[$namespace] ?? [];
        if (in_array($path, $registered, true)) {
            throw new \LogicException(sprintf('Duplicate template path for namespace %s: %s', $namespace, $path));
        }

        if ($prepend) {
            array_unshift($registered, $path);
        } else {
            $registered[] = $path;
        }

        $this->owners[$namespace] = $owner;
        $this->namespaces[$namespace] = $registered;
    }

    public function has(string $namespace): bool
    {
        return isset($this->namespaces[$namespace]);
    }

    public function ownerOf(string $namespace): ?string
    {
        return $this->owners[$namespace] ?? null;
    }

    public function exists(string $namespace, string $template): bool
    {
        foreach ($this->namespaces[$namespace] ?? [] as $path) {
            if (is_file($path . ltrim($template, '/\\'))) {
                return true;
            }
        }

        return false;
    }

    public function removeOwner(string $owner): void
    {
        foreach ($this->owners as $namespace => $registeredOwner) {
            if ($registeredOwner === $owner) {
                unset($this->owners[$namespace], $this->namespaces[$namespace]);
            }
        }
    }

    public function loader(): FilesystemLoader
    {
        $loader = $this->themeRoot === null
            ? new FilesystemLoader()
            : new FilesystemLoader($this->themeRoot);
        foreach ($this->namespaces as $namespace => $paths) {
            foreach ($paths as $path) {
                $loader->addPath($path, $namespace);
            }
        }

        return $loader;
    }
}
