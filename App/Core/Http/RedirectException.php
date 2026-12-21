<?php

declare(strict_types=1);

namespace App\Core\Http;

final class RedirectException extends \RuntimeException
{
    public function __construct(
        private readonly string $location = '/',
        private readonly int $status = 302
    ) {
        parent::__construct('Redirect to ' . $location);
    }

    public function location(): string
    {
        return $this->location;
    }

    public function status(): int
    {
        return $this->status;
    }
}
