<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Registry;

use App\Core\Routing\Route;

final class RouteRegistry
{
    /** @var array<string, Route> */
    private array $routes = [];
    /** @var array<string, string> */
    private array $owners = [];
    /** @var array<string, string> */
    private array $signatures = [];

    public function register(string $owner, Route $route): void
    {
        RegistryOwner::assert($owner);
        if (isset($this->routes[$route->name])) {
            throw new \LogicException('Duplicate route name: ' . $route->name);
        }

        foreach ($route->methods as $method) {
            $signature = $this->signature($route, $method);
            if (isset($this->signatures[$signature])) {
                throw new \LogicException('Duplicate route: ' . $signature);
            }
        }

        foreach ($route->methods as $method) {
            $this->signatures[$this->signature($route, $method)] = $route->name;
        }
        $this->routes[$route->name] = $route;
        $this->owners[$route->name] = $owner;
    }

    /** @return list<Route> */
    public function all(): array
    {
        return array_values($this->routes);
    }

    public function get(string $name): ?Route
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
            foreach ($route->methods as $method) {
                $this->signatures[$this->signature($route, $method)] = $route->name;
            }
        }
    }

    private function signature(Route $route, string $method): string
    {
        return strtoupper($method) . ' ' . $this->canonicalPattern($route->pattern);
    }

    private function canonicalPattern(string $pattern): string
    {
        $pattern = '/' . trim($pattern, '/');
        $pattern = $pattern === '/' ? '/' : rtrim($pattern, '/');

        return preg_replace('/\{[A-Za-z_][A-Za-z0-9_]*\}/', '{}', $pattern) ?? $pattern;
    }
}
