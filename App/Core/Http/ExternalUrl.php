<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Http;

final class ExternalUrl
{
    public static function http(string $url): ?string
    {
        $url = trim($url);
        if ($url === '' || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        $parts = parse_url($url);
        if (!is_array($parts)) {
            return null;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if (!in_array($scheme, ['http', 'https'], true) || empty($parts['host'])) {
            return null;
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        return $url;
    }

    public static function publicHttp(string $url): ?string
    {
        $url = self::http($url);
        if ($url === null) {
            return null;
        }

        $parts = parse_url($url);
        if (!is_array($parts)) {
            return null;
        }

        $host = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));
        if ($host === ''
            || $host === 'localhost'
            || str_ends_with($host, '.localhost')
            || str_ends_with($host, '.local')) {
            return null;
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false && !self::isPublicIp($host)) {
            return null;
        }

        return $url;
    }

    public static function resolveHttp(string $base, string $reference): ?string
    {
        $base = self::http($base);
        $reference = trim($reference);
        if ($base === null || $reference === '') {
            return null;
        }

        $absolute = self::http($reference);
        if ($absolute !== null) {
            return $absolute;
        }

        $baseParts = parse_url($base);
        if (!is_array($baseParts)) {
            return null;
        }

        $scheme = strtolower((string) ($baseParts['scheme'] ?? ''));
        $host = (string) ($baseParts['host'] ?? '');
        if ($scheme === '' || $host === '') {
            return null;
        }

        if (str_starts_with($reference, '//')) {
            return self::http($scheme . ':' . $reference);
        }

        $authorityHost = str_contains($host, ':') && !str_starts_with($host, '[') ? '[' . $host . ']' : $host;
        $authority = $authorityHost;
        if (isset($baseParts['port'])) {
            $authority .= ':' . (int) $baseParts['port'];
        }
        $origin = $scheme . '://' . $authority;
        $basePath = (string) ($baseParts['path'] ?? '/');
        if ($basePath === '') {
            $basePath = '/';
        }

        if ($reference[0] === '#') {
            $candidate = $origin . $basePath;
            if (isset($baseParts['query']) && $baseParts['query'] !== '') {
                $candidate .= '?' . $baseParts['query'];
            }
            return self::http($candidate . $reference);
        }

        if ($reference[0] === '?') {
            return self::http($origin . $basePath . $reference);
        }

        $fragment = '';
        $fragmentPosition = strpos($reference, '#');
        if ($fragmentPosition !== false) {
            $fragment = substr($reference, $fragmentPosition);
            $reference = substr($reference, 0, $fragmentPosition);
        }

        $query = '';
        $queryPosition = strpos($reference, '?');
        if ($queryPosition !== false) {
            $query = substr($reference, $queryPosition);
            $reference = substr($reference, 0, $queryPosition);
        }

        if (str_starts_with($reference, '/')) {
            $path = self::normalizePath($reference);
        } else {
            $directory = str_ends_with($basePath, '/') ? $basePath : substr($basePath, 0, (int) strrpos($basePath, '/') + 1);
            $path = self::normalizePath($directory . $reference);
        }

        return self::http($origin . $path . $query . $fragment);
    }

    public static function origin(string $origin): ?string
    {
        $origin = trim($origin);
        if (self::http($origin) === null) {
            return null;
        }

        $parts = parse_url($origin);
        if (!is_array($parts)
            || isset($parts['path'])
            || isset($parts['query'])
            || isset($parts['fragment'])) {
            return null;
        }

        return $origin;
    }

    public static function isPublicIp(string $ip): bool
    {
        $ip = trim($ip, '[]');
        return filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        ) !== false;
    }

    private static function normalizePath(string $path): string
    {
        $segments = explode('/', $path);
        $normalized = [];
        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }
            if ($segment === '..') {
                array_pop($normalized);
                continue;
            }
            $normalized[] = $segment;
        }

        $result = '/' . implode('/', $normalized);
        if ($path !== '/' && str_ends_with($path, '/')) {
            $result .= '/';
        }
        return $result;
    }
}
