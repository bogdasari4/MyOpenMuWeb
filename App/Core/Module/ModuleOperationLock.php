<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Module;

final readonly class ModuleOperationLock
{
    public function __construct(private string $lockFile)
    {
    }

    public function shared(callable $operation): mixed
    {
        return $this->withLock(LOCK_SH, $operation);
    }

    public function exclusive(callable $operation): mixed
    {
        return $this->withLock(LOCK_EX, $operation);
    }

    private function withLock(int $mode, callable $operation): mixed
    {
        $directory = dirname($this->lockFile);
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new \RuntimeException('Unable to create module operation lock directory.');
        }

        $lock = fopen($this->lockFile, 'c');
        if ($lock === false) {
            throw new \RuntimeException('Unable to open module operation lock.');
        }

        try {
            if (!flock($lock, $mode)) {
                throw new \RuntimeException('Unable to acquire module operation lock.');
            }
            return $operation();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
