<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Database;

final class DatabaseProbeException extends \RuntimeException
{
    public function __construct(
        private readonly string $table,
        ?\Throwable $previous = null
    ) {
        parent::__construct('OpenMU schema probe failed for table ' . $table . '.', 0, $previous);
    }

    public function table(): string
    {
        return $this->table;
    }
}
