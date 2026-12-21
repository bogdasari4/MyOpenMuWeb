<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Module;

final readonly class DiscoveredModule
{
    public function __construct(
        public string $directory,
        public ?ModuleManifest $manifest,
        public ?string $error = null
    ) {
        if (($this->manifest === null) === ($this->error === null)) {
            throw new \InvalidArgumentException('DiscoveredModule requires exactly one of manifest or error.');
        }
    }

    public function valid(): bool
    {
        return $this->manifest !== null;
    }
}
