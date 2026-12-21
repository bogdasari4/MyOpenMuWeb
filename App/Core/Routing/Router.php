<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Routing;

use App\Core\Http\Request;
use App\Core\Registry\RouteRegistry;

final class Router
{
    public function __construct(private readonly RouteRegistry $routes)
    {
    }

    public function match(Request $request): ?RouteMatch
    {
        foreach ($this->routes->all() as $route) {
            if (!$route->allows($request->method())) {
                continue;
            }

            $parameters = $this->matchPattern($route->pattern, $request->path());
            if ($parameters !== null) {
                return new RouteMatch($route, $parameters, $request->path(), $request->method());
            }
        }

        return null;
    }

    /** @return list<string> */
    public function allowedMethods(string $path): array
    {
        $methods = [];
        foreach ($this->routes->all() as $route) {
            if ($this->matchPattern($route->pattern, $path) === null) {
                continue;
            }
            foreach ($route->methods as $method) {
                $method = strtoupper($method);
                if (!in_array($method, $methods, true)) {
                    $methods[] = $method;
                }
            }
        }
        sort($methods);
        return $methods;
    }

    private function matchPattern(string $pattern, string $path): ?array
    {
        $names = [];
        $quoted = preg_quote($this->normalizePath($pattern), '#');
        $regex = preg_replace_callback('/\\\\\{([A-Za-z_][A-Za-z0-9_]*)\\\\\}/', function (array $match) use (&$names): string {
            $names[] = $match[1];
            return '([^/]+)';
        }, $quoted);

        if (!is_string($regex) || preg_match('#^' . $regex . '$#u', $this->normalizePath($path), $matches) !== 1) {
            return null;
        }

        array_shift($matches);
        $parameters = [];
        foreach ($names as $index => $name) {
            $parameters[$name] = rawurldecode((string) ($matches[$index] ?? ''));
        }

        return $parameters;
    }

    private function normalizePath(string $path): string
    {
        $path = '/' . trim($path, '/');
        return $path === '/' ? '/' : rtrim($path, '/');
    }
}
