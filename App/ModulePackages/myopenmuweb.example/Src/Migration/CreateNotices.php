<?php
/**
 * MyOpenMuWeb example
 * SPDX-License-Identifier: GPL-3.0-only
 */
declare(strict_types=1);
namespace MyOpenMuWeb\Example\Migration;
use App\Core\Module\{ModuleMigrationInterface, ModuleLifecycleContext};
final class CreateNotices implements ModuleMigrationInterface
{
    public function up(ModuleLifecycleContext $context): void
    {
        $table = $context->table('Item');
        $context->database()->execute("CREATE TABLE {$table} (\"Id\" text PRIMARY KEY, \"Body\" text NOT NULL, \"CreatedAt\" timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP)");
    }
}
