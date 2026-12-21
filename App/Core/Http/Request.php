<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Http;

final class Request
{
    private string $path;
    private string $basePath;

    public function __construct(
        private readonly string $method,
        string $uri,
        private readonly array $query = [],
        private readonly array $post = [],
        private readonly array $cookies = [],
        private readonly array $server = [],
        private readonly array $files = []
    ) {
        $this->basePath = $this->detectBasePath();

        $path = parse_url($uri, PHP_URL_PATH);
        $path = is_string($path) && $path !== '' ? $path : '/';
        $path = $this->normalizePath($path);

        if ($this->basePath !== '') {
            if ($path === $this->basePath) {
                $path = '/';
            } elseif (str_starts_with($path, $this->basePath . '/')) {
                $path = substr($path, strlen($this->basePath));
            }
        }

        $this->path = $path === '/index.php' ? '/' : $this->normalizePath($path);
    }

    public static function fromGlobals(): self
    {
        return new self(
            strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')),
            (string) ($_SERVER['REQUEST_URI'] ?? '/'),
            $_GET,
            $_POST,
            $_COOKIE,
            $_SERVER,
            $_FILES
        );
    }

    public function method(): string
    {
        return strtoupper($this->method);
    }

    public function isMethod(string $method): bool
    {
        return $this->method() === strtoupper($method);
    }

    /**
     * Application-internal route path, without the filesystem deployment prefix.
     */
    public function path(): string
    {
        return $this->path;
    }

    /**
     * URL path at which the application is mounted. Empty string means domain root.
     */
    public function basePath(): string
    {
        return $this->basePath;
    }

    /**
     * Converts a canonical application route such as /install into its public URL.
     */
    public function url(string $path = '/'): string
    {
        $path = $this->normalizePath($path);
        if ($this->basePath === '') {
            return $path;
        }

        return $path === '/'
            ? $this->basePath . '/'
            : $this->basePath . $path;
    }

    public function cookiePath(): string
    {
        return $this->basePath === '' ? '/' : $this->basePath . '/';
    }

    public function query(string $key, mixed $default = null): mixed
    {
        return $this->query[$key] ?? $default;
    }

    public function queryString(string $key, string $default = ''): string
    {
        $value = $this->query[$key] ?? null;
        return is_string($value) || is_int($value) ? trim((string) $value) : $default;
    }

    public function post(string $key, mixed $default = null): mixed
    {
        return $this->post[$key] ?? $default;
    }

    public function postString(string $key, string $default = ''): string
    {
        $value = $this->post[$key] ?? null;
        return is_string($value) ? $value : $default;
    }

    public function postArray(string $key): ?array
    {
        $value = $this->post[$key] ?? null;
        return is_array($value) ? $value : null;
    }

    public function hasPost(string $key): bool
    {
        return array_key_exists($key, $this->post);
    }

    public function cookie(string $key, mixed $default = null): mixed
    {
        return $this->cookies[$key] ?? $default;
    }

    public function server(string $key, mixed $default = null): mixed
    {
        return $this->server[$key] ?? $default;
    }

    public function file(string $key): ?array
    {
        $value = $this->files[$key] ?? null;
        return is_array($value) ? $value : null;
    }

    public function clientIp(): string
    {
        $value = $this->server('REMOTE_ADDR', '');
        return is_string($value) ? $value : '';
    }

    public function origin(): ?string
    {
        $value = $this->server('HTTP_ORIGIN');
        return is_string($value) && $value !== '' ? $value : null;
    }

    public function isSecure(): bool
    {
        $https = $this->server('HTTPS', '');
        if (is_string($https) && $https !== '' && strtolower($https) !== 'off') {
            return true;
        }

        return (string) $this->server('SERVER_PORT', '') === '443';
    }

    /**
     * True only when both the requested host and the peer address are loopback.
     * This is the sole HTTP exception used for local workstation installation.
     */
    public function isLoopbackRequest(): bool
    {
        $host = $this->hostName();
        if (!in_array($host, ['localhost', '127.0.0.1', '::1'], true)) {
            return false;
        }

        return in_array(strtolower($this->clientIp()), ['127.0.0.1', '::1', '::ffff:127.0.0.1'], true);
    }

    public function cookiesMustBeSecure(): bool
    {
        return $this->isSecure() || !$this->isLoopbackRequest();
    }

    private function detectBasePath(): string
    {
        $scriptName = $this->server['SCRIPT_NAME'] ?? '';
        if (!is_string($scriptName) || $scriptName === '') {
            return '';
        }

        $scriptName = str_replace('\\', '/', $scriptName);
        $directory = str_replace('\\', '/', dirname($scriptName));
        if ($directory === '/' || $directory === '.' || $directory === '') {
            return '';
        }

        return '/' . trim($directory, '/');
    }

    private function hostName(): string
    {
        $host = $this->server('HTTP_HOST', $this->server('SERVER_NAME', ''));
        if (!is_string($host)) {
            return '';
        }

        $host = strtolower(trim($host));
        if ($host === '') {
            return '';
        }

        if (str_starts_with($host, '[')) {
            $end = strpos($host, ']');
            return $end === false ? '' : substr($host, 1, $end - 1);
        }

        $separator = strrpos($host, ':');
        if ($separator !== false && substr_count($host, ':') === 1) {
            $host = substr($host, 0, $separator);
        }

        return rtrim($host, '.');
    }

    private function normalizePath(string $path): string
    {
        $path = '/' . trim($path, '/');
        return $path === '/' ? '/' : rtrim($path, '/');
    }
}
