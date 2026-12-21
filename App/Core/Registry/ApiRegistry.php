<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Registry;

use App\Core\Http\Request;

final class ApiRegistry
{
    /** @var array<string, ApiRoute> */
    private array $routes = [];
    /** @var array<string, string> */
    private array $owners = [];
    /** @var array<string, string> */
    private array $signatures = [];

    public function register(string $owner, ApiRoute $route): void
    {
        RegistryOwner::assert($owner);
        if (isset($this->routes[$route->name])) {
            throw new \LogicException('Duplicate API route name: ' . $route->name);
        }

        $signature = $this->normalizePath($route->path);
        if (isset($this->signatures[$signature])) {
            throw new \LogicException('Duplicate API route path: ' . $signature);
        }

        $this->signatures[$signature] = $route->name;
        $this->routes[$route->name] = $route;
        $this->owners[$route->name] = $owner;
    }

    public function match(Request $request): ?ApiRoute
    {
        foreach ($this->routes as $route) {
            if ($route->allows($request->method()) && $this->normalizePath($route->path) === $request->path()) {
                return $route;
            }
        }
        return null;
    }

    public function path(string $path): ?ApiRoute
    {
        $path = $this->normalizePath($path);
        foreach ($this->routes as $route) {
            if ($this->normalizePath($route->path) === $path) {
                return $route;
            }
        }
        return null;
    }

    /** @return list<string> */
    public function allowedMethods(string $path): array
    {
        $route = $this->path($path);
        if ($route === null) {
            return [];
        }
        $methods = array_values(array_unique(array_map('strtoupper', $route->methods)));
        sort($methods);
        return $methods;
    }

    public function get(string $name): ?ApiRoute
    {
        return $this->routes[$name] ?? null;
    }

    public function ownerOf(string $name): ?string
    {
        return $this->owners[$name] ?? null;
    }

    public function removeOwner(string $owner): void
    {
        foreach ($this->owners as $name => $registeredOwner) {
            if ($registeredOwner === $owner) {
                unset($this->routes[$name], $this->owners[$name]);
            }
        }
        $this->rebuildSignatures();
    }

    private function rebuildSignatures(): void
    {
        $this->signatures = [];
        foreach ($this->routes as $route) {
            $this->signatures[$this->normalizePath($route->path)] = $route->name;
        }
    }

    private function normalizePath(string $path): string
    {
        $path = '/' . trim($path, '/');
        return $path === '/' ? '/' : rtrim($path, '/');
    }
}
