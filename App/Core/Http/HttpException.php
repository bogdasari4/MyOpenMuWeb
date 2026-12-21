<?php

declare(strict_types=1);

namespace App\Core\Http;

final class HttpException extends \RuntimeException
{
    /** @param array<string,string> $headers */
    public function __construct(
        private readonly int $status,
        string $message,
        private readonly array $headers = []
    ) {
        parent::__construct($message);
        if ($status < 400 || $status > 599) {
            throw new \InvalidArgumentException('HTTP exception status must be an error status.');
        }
    }

    public function response(): Response
    {
        return new Response($this->getMessage(), $this->status, array_merge([
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'no-store',
        ], $this->headers));
    }
}
