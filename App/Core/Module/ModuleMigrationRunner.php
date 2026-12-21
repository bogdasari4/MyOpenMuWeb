<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Module;

use App\Core\ApplicationContext;

final readonly class ModuleMigrationRunner
{
    public function __construct(
        private ModuleMigrationLedger $ledger,
        private ModuleAutoloader $autoloader,
        private ModuleDatabaseOwnership $databaseOwnership
    ) {
    }

    /** @return list<string> */
    public function runPending(ModuleManifest $manifest, ApplicationContext $app): array
    {
        if ($manifest->migrations === []) {
            return [];
        }

        $this->databaseOwnership->claim($manifest);
        if ($manifest->databasePrefix !== null) {
            $this->databaseOwnership->ensureSchema($app->database);
        }

        $this->autoloader->add($manifest);
        try {
            $context = new ModuleLifecycleContext($app, $manifest->id, $this->ledger->dataPath($manifest->id), $manifest->databasePrefix);
            $applied = [];

            foreach ($manifest->migrations as $migrationId => $class) {
                $state = $this->ledger->state($manifest->id, $migrationId);
                if ($state === ModuleMigrationLedger::STATE_APPLIED) {
                    continue;
                }
                if ($state !== null) {
                    throw new \RuntimeException(sprintf(
                        'Module migration %s/%s requires manual recovery from state %s.',
                        $manifest->id,
                        $migrationId,
                        $state
                    ));
                }
                if (!class_exists($class)) {
                    throw new \RuntimeException('Module migration class cannot be autoloaded: ' . $class);
                }

                $migration = new $class();
                if (!$migration instanceof ModuleMigrationInterface) {
                    throw new \RuntimeException('Module migration class must implement ModuleMigrationInterface: ' . $class);
                }

                $this->ledger->begin($manifest->id, $migrationId);
                try {
                    $app->database->transaction(static function () use ($migration, $context): void {
                        $migration->up($context);
                    });
                    $this->ledger->complete($manifest->id, $migrationId);
                    $applied[] = $migrationId;
                } catch (\Throwable $throwable) {
                    try {
                        $this->ledger->fail($manifest->id, $migrationId, $throwable->getMessage());
                    } catch (\Throwable $ledgerFailure) {
                        throw new \RuntimeException(
                            'Module migration failed and its ledger state could not be recorded: ' . $ledgerFailure->getMessage(),
                            0,
                            $throwable
                        );
                    }
                    throw $throwable;
                }
            }

            return $applied;
        } finally {
            $this->autoloader->remove($manifest->id);
        }
    }

    public function assertComplete(ModuleManifest $manifest): void
    {
        foreach ($manifest->migrations as $migrationId => $_class) {
            $state = $this->ledger->state($manifest->id, $migrationId);
            if ($state !== ModuleMigrationLedger::STATE_APPLIED) {
                throw new \LogicException(sprintf(
                    'Enabled module has unapplied migration %s/%s (state: %s).',
                    $manifest->id,
                    $migrationId,
                    $state ?? 'pending'
                ));
            }
        }
    }
}
