<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Asset;

use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Registry\AssetRegistry;

final class AssetResponder
{
    private const PREFIX = '/assets/';
    private const CACHE_SECONDS = 3600;

    /** @var array<string, string> */
    private const MIME_TYPES = [
        'css' => 'text/css; charset=UTF-8',
        'js' => 'text/javascript; charset=UTF-8',
        'mjs' => 'text/javascript; charset=UTF-8',
        'json' => 'application/json; charset=UTF-8',
        'map' => 'application/json; charset=UTF-8',
        'txt' => 'text/plain; charset=UTF-8',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
        'avif' => 'image/avif',
        'svg' => 'image/svg+xml',
        'ico' => 'image/x-icon',
        'woff' => 'font/woff',
        'woff2' => 'font/woff2',
        'ttf' => 'font/ttf',
        'otf' => 'font/otf',
        'eot' => 'application/vnd.ms-fontobject',
    ];

    public function __construct(private readonly AssetRegistry $assets)
    {
    }

    public function respond(Request $request): ?Response
    {
        if (!str_starts_with($request->path(), self::PREFIX)) {
            return null;
        }

        if (!$request->isMethod('GET') && !$request->isMethod('HEAD')) {
            return new Response('Method not allowed.', 405, [
                'Allow' => 'GET, HEAD',
                'Content-Type' => 'text/plain; charset=UTF-8',
                'Cache-Control' => 'no-store',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        $requestPath = substr($request->path(), strlen(self::PREFIX));
        $separator = strpos($requestPath, '/');
        if ($separator === false) {
            return $this->notFound();
        }

        $namespace = substr($requestPath, 0, $separator);
        $relativePath = substr($requestPath, $separator + 1);

        try {
            $file = $this->assets->resolve($namespace, $relativePath);
        } catch (\InvalidArgumentException) {
            return $this->notFound();
        }

        if ($file === null) {
            return $this->notFound();
        }

        $extension = strtolower((string) pathinfo($file, PATHINFO_EXTENSION));
        $contentType = self::MIME_TYPES[$extension] ?? null;
        if ($contentType === null) {
            return $this->notFound();
        }

        $size = filesize($file);
        $modified = filemtime($file);
        if ($size === false || $modified === false) {
            return $this->notFound();
        }

        $etag = sprintf('"%x-%x"', $modified, $size);
        $headers = [
            'Content-Type' => $contentType,
            'Content-Length' => (string) $size,
            'Cache-Control' => 'public, max-age=' . self::CACHE_SECONDS,
            'ETag' => $etag,
            'Last-Modified' => gmdate('D, d M Y H:i:s', $modified) . ' GMT',
            'X-Content-Type-Options' => 'nosniff',
        ];

        $ifNoneMatch = $request->server('HTTP_IF_NONE_MATCH', '');
        if (is_string($ifNoneMatch) && trim($ifNoneMatch) === $etag) {
            unset($headers['Content-Length']);
            return new Response('', 304, $headers);
        }

        if ($request->isMethod('HEAD')) {
            return new Response('', 200, $headers);
        }

        $body = file_get_contents($file);
        if ($body === false) {
            return $this->notFound();
        }

        return new Response($body, 200, $headers);
    }

    private function notFound(): Response
    {
        return new Response('Asset not found.', 404, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
