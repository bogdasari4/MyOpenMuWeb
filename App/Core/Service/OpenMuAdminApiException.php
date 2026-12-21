<?php

declare(strict_types=1);

namespace App\Core\Service;

final class OpenMuAdminApiException extends \RuntimeException
{
    public const REQUEST_FAILED = 'request_failed';
    public const INVALID_JSON = 'invalid_json';
    public const CONTRACT_MISMATCH = 'contract_mismatch';

    public function __construct(
        private readonly string $reason,
        ?\Throwable $previous = null
    ) {
        parent::__construct('OpenMU Admin API probe failed: ' . $reason, 0, $previous);
    }

    public function reason(): string
    {
        return $this->reason;
    }
}
