<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core;

use App\Core\Asset\AssetResponder;
use App\Core\Cache\CacheFactory;
use App\Core\Config\ConfigRepository;
use App\Core\Database\Database;
use App\Core\Event\EventDispatcher;
use App\Core\Http\Request;
use App\Core\Install\InstallationService;
use App\Core\Module\{ModuleDependencyResolver, ModuleDiscovery, ModuleInstaller, ModuleLifecycle, ModuleMigrationLedger, ModuleMigrationRunner, ModulePackageValidator, ModuleRecovery, ModuleRegistry, ModuleRuntime, ModuleUpdater};
use App\Core\Registry\{ApiRegistry, AssetRegistry, BlockRegistry, ConfigRegistry, MenuRegistry, RouteRegistry, TranslationRegistry};
use App\Core\Routing\Router;
use App\Core\Security\RateLimiter;
use App\Core\Scheduler\{Scheduler, SchedulerRegistry};
use App\Core\Settings\SystemSettingsService;
use App\Core\Service\{AccountService, AuthService, CharacterService, GuildService, NewsService, RankingService, ServerService};
use App\Core\Template\TemplateRegistry;
use App\Core\Translation\Translator;

final class ApplicationContext
{
    public function __construct(
        public readonly Paths $paths,
        public readonly ConfigRepository $config,
        public readonly Translator $translator,
        public readonly Request $request,
        public readonly SessionManager $session,
        public readonly CacheFactory $cache,
        public readonly Database $database,
        public readonly AuthService $auth,
        public readonly AccountService $account,
        public readonly CharacterService $character,
        public readonly GuildService $guild,
        public readonly RankingService $ranking,
        public readonly ServerService $server,
        public readonly NewsService $news,
        public readonly RouteRegistry $routes,
        public readonly Router $router,
        public readonly MenuRegistry $menus,
        public readonly ApiRegistry $api,
        public readonly TemplateRegistry $templates,
        public readonly BlockRegistry $blocks,
        public readonly ConfigRegistry $configRegistry,
        public readonly TranslationRegistry $translationRegistry,
        public readonly AssetRegistry $assets,
        public readonly AssetResponder $assetResponder,
        public readonly EventDispatcher $events,
        public readonly RateLimiter $rateLimiter,
        public readonly SchedulerRegistry $scheduledTasks,
        public readonly Scheduler $scheduler,
        public readonly InstallationService $installation,
        public readonly ?SystemSettingsService $settings,
        public readonly ModuleDiscovery $moduleDiscovery,
        public readonly ModuleRegistry $moduleRegistry,
        public readonly ModulePackageValidator $modulePackageValidator,
        public readonly ModuleDependencyResolver $moduleDependencies,
        public readonly ModuleMigrationLedger $moduleMigrationLedger,
        public readonly ModuleMigrationRunner $moduleMigrations,
        public readonly ModuleRecovery $moduleRecovery,
        public readonly ModuleInstaller $moduleInstaller,
        public readonly ModuleUpdater $moduleUpdater,
        public readonly ModuleLifecycle $moduleLifecycle,
        public readonly ModuleRuntime $modules
    ) {
    }
}
