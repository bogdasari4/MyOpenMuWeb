<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Registry;

use App\Core\Http\ExternalUrl;

final readonly class ApiRoute
{
    /** @param list<string> $methods @param list<string> $corsOrigins */
    public function __construct(
        public string $name,
        public array $methods,
        public string $path,
        public string $handler,
        public bool $localOnly = false,
        public int $publicCacheSeconds = 0,
        public array $corsOrigins = [],
        public bool $csrfProtected = false
    ) {
        if ($methods === []) {
            throw new \InvalidArgumentException('API route must declare at least one method.');
        }
        if ($publicCacheSeconds < 0) {
            throw new \InvalidArgumentException('API cache lifetime cannot be negative.');
        }
        foreach ($corsOrigins as $origin) {
            if (!is_string($origin) || ExternalUrl::origin($origin) === null) {
                throw new \InvalidArgumentException('API CORS origins must be explicit HTTP origins.');
            }
        }

        foreach ($methods as $method) {
            if (!is_string($method) || !in_array(strtoupper($method), ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE'], true)) {
                throw new \InvalidArgumentException('Unsupported API method.');
            }
            if ($this->isUnsafe($method) && !$localOnly && !$csrfProtected) {
                throw new \InvalidArgumentException('State-changing public API routes must be CSRF protected.');
            }
        }
    }

    public function allows(string $method): bool
    {
        return in_array(strtoupper($method), array_map('strtoupper', $this->methods), true);
    }

    public function allowsOrigin(?string $origin): bool
    {
        return $origin !== null && in_array($origin, $this->corsOrigins, true);
    }

    public function requiresCsrf(string $method): bool
    {
        return $this->csrfProtected && $this->isUnsafe($method);
    }

    private function isUnsafe(string $method): bool
    {
        return !in_array(strtoupper($method), ['GET', 'HEAD', 'OPTIONS'], true);
    }
}
