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
use App\Core\Cache\CacheFactory;
use App\Core\Config\ConfigRepository;
use App\Core\Database\Database;
use App\Core\Paths;

final readonly class ModuleLifecycleContext
{
    public function __construct(
        private ApplicationContext $app,
        private string $moduleId,
        private string $moduleDataPath,
        private ?string $databasePrefix
    ) {
        ModuleId::assertExternal($moduleId);
    }

    public function id(): string
    {
        return $this->moduleId;
    }

    public function table(string $suffix): string
    {
        return ModuleDatabaseOwnership::tableName($this->databasePrefix, $suffix);
    }

    public function paths(): Paths
    {
        return $this->app->paths;
    }

    public function config(): ConfigRepository
    {
        return $this->app->config;
    }

    public function cache(): CacheFactory
    {
        return $this->app->cache;
    }

    public function database(): Database
    {
        return $this->app->database;
    }

    public function dataPath(): string
    {
        return rtrim($this->moduleDataPath, '/\\') . DIRECTORY_SEPARATOR;
    }
}
