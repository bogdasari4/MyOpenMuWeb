<?php

declare(strict_types=1);

namespace App\Core\Routing;

final readonly class RouteMatch
{
    public function __construct(
        public Route $route,
        private array $parameters,
        public string $path,
        public string $method
    ) {
    }

    public function parameter(string $name, mixed $default = null): mixed
    {
        return $this->parameters[$name] ?? $default;
    }

    public function parameters(): array
    {
        return $this->parameters;
    }
}
