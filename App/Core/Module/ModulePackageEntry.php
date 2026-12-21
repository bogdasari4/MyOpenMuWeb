<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Module;

final readonly class ModulePackageEntry
{
    public function __construct(
        public string $path,
        public int $flags,
        public int $method,
        public int $crc32,
        public int $compressedSize,
        public int $uncompressedSize,
        public int $localHeaderOffset,
        public bool $directory
    ) {
    }
}
