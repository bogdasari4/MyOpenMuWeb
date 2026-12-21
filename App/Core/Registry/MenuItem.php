<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Registry;

final readonly class MenuItem
{
    public function __construct(
        public string $id,
        public string $link,
        public int $position,
        public bool $requiresLogin = false,
        public ?string $label = null
    ) {
    }

    public function toArray(): array
    {
        return [
            'link' => $this->link,
            'position' => $this->position,
            'requiresLogin' => $this->requiresLogin,
            'name' => $this->label,
        ];
    }
}
