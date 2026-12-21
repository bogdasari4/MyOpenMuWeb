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
use App\Core\Service\{AccountService, AuthService, CharacterService, GuildService, RankingService, ServerService};
use App\Core\Translation\Translator;

final readonly class ModuleContext
{
    public function __construct(
        private ApplicationContext $app,
        private string $moduleId,
        private ?string $databasePrefix,
        private ModuleExtensions $extensions,
        private ModuleRuntime $runtime
    ) {
    }

    public function id(): string
    {
        return $this->moduleId;
    }

    public function table(string $suffix): string
    {
        return ModuleDatabaseOwnership::tableName($this->databasePrefix, $suffix);
    }

    public function extensions(): ModuleExtensions
    {
        return $this->extensions;
    }

    public function config(): ConfigRepository
    {
        return $this->app->config;
    }

    public function adminPath(string $suffix = ''): string
    {
        $base = $this->app->installation->adminPath();
        $suffix = trim($suffix, '/');
        return $suffix === '' ? $base : $base . '/' . $suffix;
    }

    public function optionalService(string $moduleId, string $name, string $contract): ?object
    {
        return $this->runtime->optionalService($this->moduleId, $moduleId, $name, $contract);
    }

    public function settings(): array
    {
        return $this->app->configRegistry->get($this->moduleId);
    }

    public function saveSettings(array $overrides): array
    {
        return $this->app->configRegistry->save($this->moduleId, $overrides);
    }

    public function translator(): Translator
    {
        return $this->app->translator;
    }

    public function cache(): CacheFactory
    {
        return $this->app->cache;
    }

    public function database(): Database
    {
        return $this->app->database;
    }

    public function auth(): AuthService
    {
        return $this->app->auth;
    }

    public function account(): AccountService
    {
        return $this->app->account;
    }

    public function character(): CharacterService
    {
        return $this->app->character;
    }

    public function guild(): GuildService
    {
        return $this->app->guild;
    }

    public function ranking(): RankingService
    {
        return $this->app->ranking;
    }

    public function server(): ServerService
    {
        return $this->app->server;
    }
}
