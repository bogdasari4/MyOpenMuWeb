<?php

declare(strict_types=1);

namespace App\Core\Module;

interface ModuleMigrationInterface
{
    public function up(ModuleLifecycleContext $context): void;
}
