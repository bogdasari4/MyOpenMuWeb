<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Module;

interface ModuleInterface
{
    public function id(): string;

    public function coreApiVersion(): int;

    public function register(ModuleContext $context): void;

    public function activate(ModuleLifecycleContext $context): void;

    public function deactivate(ModuleLifecycleContext $context): void;
}
