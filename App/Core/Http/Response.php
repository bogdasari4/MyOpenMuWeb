<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Http;

final class Response
{
    /** @var array<string, list<string>> */
    private array $headers = [];

    public function __construct(
        private string $body = '',
        private int $status = 200,
        array $headers = []
    ) {
        foreach ($headers as $name => $value) {
            if (is_array($value)) {
                foreach ($value as $entry) {
                    $this->addHeader((string) $name, (string) $entry);
                }
            } else {
                $this->setHeader((string) $name, (string) $value);
            }
        }
    }

    public static function html(string $body, int $status = 200): self
    {
        return new self($body, $status, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'no-store',
        ]);
    }

    public static function binary(string $body, string $contentType, int $status = 200): self
    {
        return new self($body, $status, ['Content-Type' => $contentType]);
    }

    public static function redirect(string $location, int $status = 302): self
    {
        return new self('', $status, [
            'Location' => $location,
            'Cache-Control' => 'no-store',
        ]);
    }

    public function status(): int
    {
        return $this->status;
    }

    public function body(): string
    {
        return $this->body;
    }

    /** @return array<string, list<string>> */
    public function headers(): array
    {
        return $this->headers;
    }

    public function setHeader(string $name, string $value): self
    {
        $this->headers[$name] = [$value];
        return $this;
    }

    public function addHeader(string $name, string $value): self
    {
        $this->headers[$name][] = $value;
        return $this;
    }

    public function withCookie(
        string $name,
        string $value,
        int $expires,
        string $path = '/',
        bool $secure = true
    ): self {
        $cookie = rawurlencode($name) . '=' . rawurlencode($value)
            . '; Expires=' . gmdate('D, d M Y H:i:s T', $expires)
            . '; Path=' . $path;
        if ($secure) {
            $cookie .= '; Secure';
        }
        $cookie .= '; HttpOnly; SameSite=Lax';

        return $this->addHeader('Set-Cookie', $cookie);
    }

    public function send(): void
    {
        if (!headers_sent()) {
            http_response_code($this->status);
            foreach ($this->headers as $name => $values) {
                foreach ($values as $index => $value) {
                    header($name . ': ' . $value, $index === 0);
                }
            }
        }

        echo $this->body;
    }
}
