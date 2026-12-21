<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Install;

final class InstallationException extends \RuntimeException
{
    /** @param array<string,scalar|null> $parameters */
    public function __construct(
        private readonly string $translationKey,
        private readonly array $parameters = [],
        ?\Throwable $previous = null
    ) {
        parent::__construct($translationKey, 0, $previous);
    }

    public function translationKey(): string
    {
        return $this->translationKey;
    }

    /** @return array<string,scalar|null> */
    public function parameters(): array
    {
        return $this->parameters;
    }
}
