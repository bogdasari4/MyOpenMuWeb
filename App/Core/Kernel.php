<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core;

use App\Alert;
use App\Core\Action\{ActionHandler, LanguageAction, LogoutAction, SelectCharacterAction};
use App\Core\Admin\{AdminAccessPage, AdminDashboardPage, AdminLogoutAction, AdminModuleInstallPage, AdminModulePage, AdminModulesPage, AdminPageSettingsPage, AdminSettingsPage};
use App\Core\Asset\AssetResponder;
use App\Core\Api\{ApiHandler, GuildMark};
use App\Core\Cache\CacheFactory;
use App\Core\Config\ConfigRepository;
use App\Core\Database\Database;
use App\Core\Event\EventDispatcher;
use App\Core\Http\{HttpException, RedirectException, Request, Response};
use App\Core\Install\{InstallationService, InstallLanguageAction, InstallPage};
use App\Core\News\{NewsFeedParser, NewsFetcher};
use App\Core\Module\{ModuleAutoloader, ModuleDatabaseOwnership, ModuleDependencyResolver, ModuleDiscovery, ModuleFactory, ModuleInstaller, ModuleLifecycle, ModuleMigrationLedger, ModuleMigrationRunner, ModuleOperationLock, ModulePackageValidator, ModuleRecovery, ModuleRegistry, ModuleRuntime, ModuleStorage, ModuleUpdater};
use App\Core\Registry\{ApiRegistry, ApiRoute, AssetRegistry, BlockRegistry, ConfigRegistry, MenuItem, MenuRegistry, RouteRegistry, TranslationRegistry};
use App\Core\Repository\{AccountRepository, CharacterRepository, GuildRepository, RankingRepository, ServerRepository};
use App\Core\Routing\{Route, Router};
use App\Core\Service\{AccountService, AuthService, CharacterService, GuildService, NewsService, OpenMuAdminApi, RankingService, ServerService};
use App\Core\Security\RateLimiter;
use App\Core\Scheduler\{Scheduler, SchedulerRegistry};
use App\Core\Settings\SystemSettingsService;
use App\Core\Template\{Renderer, TemplateRegistry};
use App\Core\Translation\{LanguageCatalog, Translator};
use App\Core\View\Block\{AccountMenuBlock, RankingInfoBlock, ServerInfoBlock, SignInFormBlock};

final class Kernel
{
    private ?ApplicationContext $context = null;

    public function __construct(
        private readonly string $root,
        private readonly ?Request $request = null
    ) {
    }

    public function run(): void
    {
        $context = null;
        try {
            $context = $this->boot();
            $context->events->dispatch(EventDispatcher::HTTP_REQUEST, $context->request);
            $path = $context->request->path();
            $response = $path === '/api' || str_starts_with($path, '/api/')
                ? $this->handleApi($context)
                : $this->handleIndex($context);
        } catch (HttpException $http) {
            $response = $http->response();
        } catch (\Throwable $throwable) {
            $response = $this->handleFailure($throwable, $context?->translator);
        }

        if ($context !== null) {
            $context->events->dispatch(EventDispatcher::HTTP_RESPONSE, $response);
        }
        $response->send();
    }

    public function boot(): ApplicationContext
    {
        if ($this->context !== null) {
            return $this->context;
        }

        error_reporting(E_ALL);
        ini_set('default_charset', 'utf-8');

        if (ob_get_level() === 0) {
            ob_start();
        }

        $paths = new Paths($this->root);
        $config = new ConfigRepository($paths);
        $system = $config->get('system');
        $request = $this->request ?? Request::fromGlobals();
        $templateName = (string) $system['template'];

        date_default_timezone_set((string) $system['timezone']);

        $translationRegistry = new TranslationRegistry();
        $languageCatalog = new LanguageCatalog($paths);
        $translator = new Translator($paths, $config, $translationRegistry, $request->cookie('LanguageCode'), $languageCatalog);
        $database = new Database($config);

        $accountRepository = new AccountRepository($database);
        $characterRepository = new CharacterRepository($database);
        $guildRepository = new GuildRepository($database);
        $rankingRepository = new RankingRepository($database);
        $serverRepository = new ServerRepository($database);

        $openMu = new OpenMuAdminApi($config);
        $installation = new InstallationService($paths, $config, $database, $openMu);
        $installed = $installation->isInstalled();
        $settings = $installed ? new SystemSettingsService($paths, $config, $installation, $languageCatalog) : null;
        $auth = new AuthService($database, $accountRepository);
        $account = new AccountService($database, $accountRepository);
        $character = new CharacterService($database, $characterRepository, $accountRepository, $openMu, $config);
        $guild = new GuildService($guildRepository, $config, $translator);
        $ranking = new RankingService($rankingRepository, $config);
        $server = new ServerService($serverRepository, $config);
        $news = new NewsService(new NewsFetcher(), new NewsFeedParser());

        $routes = new RouteRegistry();
        $menus = new MenuRegistry();
        $api = new ApiRegistry();
        $themeRoot = $paths->activeTemplate($templateName);
        $templates = new TemplateRegistry(is_dir($themeRoot) ? $themeRoot : null);
        $blocks = new BlockRegistry();
        $configRegistry = new ConfigRegistry($paths->moduleData());
        $assets = new AssetRegistry();
        $assetResponder = new AssetResponder($assets);
        $events = new EventDispatcher();
        $rateLimiter = new RateLimiter($paths->rateLimit());
        $scheduledTasks = new SchedulerRegistry();
        $scheduler = new Scheduler($scheduledTasks, $paths->schedulerStateFile(), $paths->schedulerLockFile());
        $cache = new CacheFactory($paths, $config);
        $moduleDiscovery = new ModuleDiscovery($paths->modules());
        $moduleRegistry = new ModuleRegistry($paths->moduleRegistryFile(), ModuleRuntime::CORE_MODULE_API);
        $modulePackageValidator = new ModulePackageValidator(ModuleRuntime::CORE_MODULE_API);
        $moduleDependencies = new ModuleDependencyResolver($moduleRegistry);
        $moduleOperationLock = new ModuleOperationLock($paths->moduleOperationLockFile());
        $moduleStorage = new ModuleStorage($paths->modules(), $paths->moduleData());
        $moduleAutoloader = new ModuleAutoloader($paths->modules());
        $moduleFactory = new ModuleFactory($moduleAutoloader);
        $moduleDatabaseOwnership = new ModuleDatabaseOwnership($moduleStorage, $moduleRegistry);
        $moduleMigrationLedger = new ModuleMigrationLedger($paths->moduleData());
        $moduleMigrations = new ModuleMigrationRunner($moduleMigrationLedger, $moduleAutoloader, $moduleDatabaseOwnership);
        $modules = new ModuleRuntime($moduleRegistry, $moduleFactory, $moduleStorage, $moduleDependencies);
        $moduleInstaller = new ModuleInstaller(
            $moduleStorage,
            $moduleRegistry,
            $modulePackageValidator,
            $moduleDependencies,
            $moduleDatabaseOwnership,
            $database,
            $moduleOperationLock
        );
        $moduleUpdater = new ModuleUpdater(
            $moduleStorage,
            $moduleRegistry,
            $modulePackageValidator,
            $moduleDependencies,
            $moduleMigrationLedger,
            $moduleDatabaseOwnership,
            $moduleOperationLock
        );
        $moduleLifecycle = new ModuleLifecycle(
            $moduleRegistry,
            $moduleDependencies,
            $moduleFactory,
            $moduleMigrations,
            $modules,
            $moduleStorage,
            $moduleDatabaseOwnership,
            $moduleOperationLock
        );
        $moduleRecovery = new ModuleRecovery($moduleStorage, $moduleRegistry, $moduleMigrationLedger, $moduleDatabaseOwnership, $database, $moduleOperationLock);

        $this->registerCoreRoutes($routes, $installed ? $installation->adminPath() : null);
        $this->registerCoreMenus($menus, $translator);
        $this->registerCoreApi($api);
        $this->registerCoreTemplates($templates, $paths, $templateName);
        $this->registerCoreBlocks($blocks);
        $this->registerCoreAssets($assets, $paths, $templateName);

        $context = new ApplicationContext(
            $paths,
            $config,
            $translator,
            $request,
            new SessionManager($request->cookiePath(), $request->cookiesMustBeSecure()),
            $cache,
            $database,
            $auth,
            $account,
            $character,
            $guild,
            $ranking,
            $server,
            $news,
            $routes,
            new Router($routes),
            $menus,
            $api,
            $templates,
            $blocks,
            $configRegistry,
            $translationRegistry,
            $assets,
            $assetResponder,
            $events,
            $rateLimiter,
            $scheduledTasks,
            $scheduler,
            $installation,
            $settings,
            $moduleDiscovery,
            $moduleRegistry,
            $modulePackageValidator,
            $moduleDependencies,
            $moduleMigrationLedger,
            $moduleMigrations,
            $moduleRecovery,
            $moduleInstaller,
            $moduleUpdater,
            $moduleLifecycle,
            $modules
        );

        if ($installed) {
            $moduleRecovery->reconcile();
            $moduleLifecycle->bootEnabled($context);
        }
        $events->dispatch(EventDispatcher::CORE_BOOTED, $context);
        return $this->context = $context;
    }

    private function handleIndex(ApplicationContext $context): Response
    {
        $assetResponse = $context->assetResponder->respond($context->request);
        if ($assetResponse !== null) {
            return $assetResponse;
        }

        $context->session->start();
        $installed = $context->installation->isInstalled();
        $path = $context->request->path();
        $installRoute = $path === '/install' || str_starts_with($path, '/install/');

        if (!$installed && !$installRoute) {
            return Response::redirect($context->request->url('/install'), $context->request->isMethod('POST') ? 303 : 302);
        }
        if ($installed && $installRoute && !($path === '/install/complete' && $context->session->hasInstallationResult())) {
            return new Response((string) $context->translator->get('http.notFound', 'Not found.'), 404, [
                'Content-Type' => 'text/plain; charset=UTF-8',
                'Cache-Control' => 'no-store',
            ]);
        }

        if ($installed && (($context->config->get('system')['scheduler']['mode'] ?? null) === 'request')) {
            $context->scheduler->runDue('request');
        }

        $match = $context->router->match($context->request);
        $renderer = new Renderer($context);

        if ($match === null) {
            $allowedMethods = $context->router->allowedMethods($context->request->path());
            if ($allowedMethods !== []) {
                return new Response((string) $context->translator->get('http.methodNotAllowed', 'Method not allowed.'), 405, [
                    'Allow' => implode(', ', $allowedMethods),
                    'Content-Type' => 'text/plain; charset=UTF-8',
                    'Cache-Control' => 'no-store',
                ]);
            }

            return new Response($context->translator->alert(0x23b), 404, [
                'Content-Type' => 'text/plain; charset=UTF-8',
                'Cache-Control' => 'no-store',
            ]);
        }

        $context->events->dispatch(EventDispatcher::WEB_ROUTE_MATCHED, $match);

        if ($context->request->isMethod('POST')
            && !$context->session->verifyCsrfToken($context->request->post('_csrf'))) {
            return new Response((string) $context->translator->get('http.invalidCsrf', 'Invalid CSRF token.'), 403, [
                'Content-Type' => 'text/plain; charset=UTF-8',
                'Cache-Control' => 'no-store',
            ]);
        }

        try {
            if ($match->route->type === Route::ACTION) {
                $handler = new ($match->route->handler)();
                if (!$handler instanceof ActionHandler) {
                    throw new \LogicException('Invalid action handler: ' . $match->route->handler);
                }
                return $handler->handle($context, $match);
            }

            return $renderer->render($match);
        } catch (RedirectException $redirect) {
            $status = $context->request->isMethod('POST') && in_array($redirect->status(), [301, 302], true)
                ? 303
                : $redirect->status();
            return Response::redirect($context->request->url($redirect->location()), $status);
        } catch (Alert $alert) {
            if ($context->request->isMethod('POST') && $alert->redirect() !== '') {
                $context->session->flash($alert->codeValue(), $alert->type());
                return Response::redirect($context->request->url($alert->redirect()), 303);
            }

            return $renderer->renderAlert($alert, $match);
        }
    }

    private function handleApi(ApplicationContext $context): Response
    {
        if (!$context->installation->isInstalled()) {
            return new Response('Application is not installed.', 503, [
                'Content-Type' => 'text/plain; charset=UTF-8',
                'Cache-Control' => 'no-store',
            ]);
        }

        $route = $context->api->path($context->request->path());
        if ($route === null) {
            return new Response('API route not found.', 404, [
                'Content-Type' => 'text/plain; charset=UTF-8',
                'Cache-Control' => 'no-store',
            ]);
        }

        $context->events->dispatch(EventDispatcher::API_ROUTE_MATCHED, $route);

        $origin = $context->request->origin();
        if ($context->request->isMethod('OPTIONS')) {
            if (!$route->allowsOrigin($origin)) {
                return new Response('Access denied.', 403, [
                    'Content-Type' => 'text/plain; charset=UTF-8',
                    'Cache-Control' => 'no-store',
                ]);
            }

            return (new Response('', 204, [
                'Cache-Control' => 'no-store',
                'Access-Control-Allow-Origin' => (string) $origin,
                'Access-Control-Allow-Methods' => implode(', ', $route->methods),
                'Access-Control-Allow-Headers' => 'Content-Type, X-CSRF-Token',
                'Access-Control-Max-Age' => '600',
                'Vary' => 'Origin',
            ]));
        }

        if (!$route->allows($context->request->method())) {
            return new Response('Method not allowed.', 405, [
                'Allow' => implode(', ', $context->api->allowedMethods($context->request->path())),
                'Content-Type' => 'text/plain; charset=UTF-8',
                'Cache-Control' => 'no-store',
            ]);
        }

        if ($route->localOnly && !in_array($context->request->clientIp(), ['127.0.0.1', '::1'], true)) {
            return new Response('Access denied.', 403, [
                'Content-Type' => 'text/plain; charset=UTF-8',
                'Cache-Control' => 'no-store',
            ]);
        }

        if ($route->requiresCsrf($context->request->method())) {
            $context->session->start();
            $token = $context->request->server('HTTP_X_CSRF_TOKEN', $context->request->post('_csrf'));
            if (!$context->session->verifyCsrfToken($token)) {
                return new Response('Invalid CSRF token.', 403, [
                    'Content-Type' => 'text/plain; charset=UTF-8',
                    'Cache-Control' => 'no-store',
                ]);
            }
        }

        $handler = new $route->handler();
        if (!$handler instanceof ApiHandler) {
            throw new \LogicException('Invalid API handler: ' . $route->handler);
        }

        $response = $handler->handle($context);
        if ($route->publicCacheSeconds > 0 && ($context->request->isMethod('GET') || $context->request->isMethod('HEAD'))) {
            $response->setHeader('Cache-Control', 'public, max-age=' . $route->publicCacheSeconds);
        } else {
            $response->setHeader('Cache-Control', 'no-store');
        }

        if ($route->allowsOrigin($origin)) {
            $response
                ->setHeader('Access-Control-Allow-Origin', (string) $origin)
                ->setHeader('Vary', 'Origin');
        }

        return $response;
    }

    private function registerCoreRoutes(RouteRegistry $routes, ?string $adminPath): void
    {
        $pageMethods = ['GET'];
        $formMethods = ['GET', 'POST'];

        $routes->register('core', new Route('install.language', $pageMethods, '/install', Route::PAGE, InstallPage::class, 'install', null, null, 'Install.html', 'system', true));
        $routes->register('core', new Route('install.language.select', ['POST'], '/install/language', Route::ACTION, InstallLanguageAction::class));
        $routes->register('core', new Route('install.requirements', $formMethods, '/install/requirements', Route::PAGE, InstallPage::class, 'install', null, null, 'Install.html', 'system', true));
        $routes->register('core', new Route('install.database', $formMethods, '/install/database', Route::PAGE, InstallPage::class, 'install', null, null, 'Install.html', 'system', true));
        $routes->register('core', new Route('install.server-api', $formMethods, '/install/server-api', Route::PAGE, InstallPage::class, 'install', null, null, 'Install.html', 'system', true));
        $routes->register('core', new Route('install.complete', $pageMethods, '/install/complete', Route::PAGE, InstallPage::class, 'install', null, null, 'Install.html', 'system', true));
        if ($adminPath !== null) {
            $routes->register('core', new Route('admin.access', $formMethods, $adminPath, Route::PAGE, AdminAccessPage::class, 'admin', null, null, 'AdminAccess.html', 'system', true));
            $routes->register('core', new Route('admin.dashboard', $pageMethods, $adminPath . '/dashboard', Route::PAGE, AdminDashboardPage::class, 'admin', null, null, 'Admin/Dashboard.html', 'system', true));
            $routes->register('core', new Route('admin.modules', $pageMethods, $adminPath . '/modules', Route::PAGE, AdminModulesPage::class, 'admin', null, null, 'Admin/Modules.html', 'system', true));
            $routes->register('core', new Route('admin.module.install', $formMethods, $adminPath . '/modules/install', Route::PAGE, AdminModuleInstallPage::class, 'admin', null, null, 'Admin/ModuleInstall.html', 'system', true));
            $routes->register('core', new Route('admin.module', $formMethods, $adminPath . '/modules/{id}', Route::PAGE, AdminModulePage::class, 'admin', null, null, 'Admin/Module.html', 'system', true));
            $routes->register('core', new Route('admin.settings.default', $pageMethods, $adminPath . '/settings', Route::PAGE, AdminSettingsPage::class, 'admin', null, null, 'Admin/Settings.html', 'system', true));
            $routes->register('core', new Route('admin.settings.pages.default', $pageMethods, $adminPath . '/settings/pages', Route::PAGE, AdminPageSettingsPage::class, 'admin', null, null, 'Admin/PageSettings.html', 'system', true));
            $routes->register('core', new Route('admin.settings.pages', $formMethods, $adminPath . '/settings/pages/{page}', Route::PAGE, AdminPageSettingsPage::class, 'admin', null, null, 'Admin/PageSettings.html', 'system', true));
            $routes->register('core', new Route('admin.settings', $formMethods, $adminPath . '/settings/{section}', Route::PAGE, AdminSettingsPage::class, 'admin', null, null, 'Admin/Settings.html', 'system', true));
            $routes->register('core', new Route('admin.logout', ['POST'], $adminPath . '/logout', Route::ACTION, AdminLogoutAction::class));
        }

        $routes->register('core', new Route('main', $pageMethods, '/', Route::PAGE, \App\Pages\Main::class, 'main', null, null, 'Main.html', 'pages'));
        $routes->register('core', new Route('ranking.character.default', $pageMethods, '/ranking', Route::PAGE, \App\Pages\Ranking::class, 'ranking', 'character', \App\Pages\Ranking\Character::class, 'Character.html', 'ranking'));
        $routes->register('core', new Route('ranking.character', $pageMethods, '/ranking/character', Route::PAGE, \App\Pages\Ranking::class, 'ranking', 'character', \App\Pages\Ranking\Character::class, 'Character.html', 'ranking'));
        $routes->register('core', new Route('ranking.guild', $pageMethods, '/ranking/guild', Route::PAGE, \App\Pages\Ranking::class, 'ranking', 'guild', \App\Pages\Ranking\Guild::class, 'Guild.html', 'ranking'));
        $routes->register('core', new Route('about', $pageMethods, '/about', Route::PAGE, \App\Pages\About::class, 'about', null, null, 'About.html', 'pages'));
        $routes->register('core', new Route('downloads', $pageMethods, '/downloads', Route::PAGE, \App\Pages\Downloads::class, 'downloads', null, null, 'Downloads.html', 'pages'));
        $routes->register('core', new Route('character', $pageMethods, '/character/{name}', Route::PAGE, \App\Pages\Character::class, 'character', null, null, 'Character.html', 'pages'));
        $routes->register('core', new Route('guild', $pageMethods, '/guild/{name}', Route::PAGE, \App\Pages\Guild::class, 'guild', null, null, 'Guild.html', 'pages'));
        $routes->register('core', new Route('signup', $formMethods, '/signup', Route::PAGE, \App\Pages\SignUp::class, 'signup', null, null, 'SignUp.html', 'pages'));
        $routes->register('core', new Route('sigin', $formMethods, '/sigin', Route::PAGE, \App\Pages\SigIn::class, 'sigin', null, null, 'SigIn.html', 'pages'));
        $routes->register('core', new Route('account.information.default', $pageMethods, '/account', Route::PAGE, \App\Pages\Account::class, 'account', 'information', \App\Pages\Account\Information::class, 'Information.html', 'account'));
        $routes->register('core', new Route('account.information', $pageMethods, '/account/information', Route::PAGE, \App\Pages\Account::class, 'account', 'information', \App\Pages\Account\Information::class, 'Information.html', 'account'));
        $routes->register('core', new Route('account.changepass', $formMethods, '/account/changepass', Route::PAGE, \App\Pages\Account::class, 'account', 'changepass', \App\Pages\Account\ChangePass::class, 'ChangePass.html', 'account'));
        $routes->register('core', new Route('account.reset', $formMethods, '/account/reset', Route::PAGE, \App\Pages\Account::class, 'account', 'reset', \App\Pages\Account\Reset::class, 'Reset.html', 'account'));
        $routes->register('core', new Route('account.addstats', $formMethods, '/account/addstats', Route::PAGE, \App\Pages\Account::class, 'account', 'addstats', \App\Pages\Account\AddStats::class, 'AddStats.html', 'account'));
        $routes->register('core', new Route('account.teleport', $formMethods, '/account/teleport', Route::PAGE, \App\Pages\Account::class, 'account', 'teleport', \App\Pages\Account\Teleport::class, 'Teleport.html', 'account'));
        $routes->register('core', new Route('logout', ['POST'], '/logout', Route::ACTION, LogoutAction::class));
        $routes->register('core', new Route('account.select-character', ['POST'], '/account/select-character', Route::ACTION, SelectCharacterAction::class));
        $routes->register('core', new Route('language.select', ['POST'], '/language', Route::ACTION, LanguageAction::class));
    }

    private function registerCoreMenus(MenuRegistry $menus, Translator $translator): void
    {
        $adminLabel = static fn(string $key, string $fallback): string => (string) $translator->get(
            'admin.menu.' . $key,
            $fallback
        );

        foreach ([
            ['header', new MenuItem('main', '/', 10)],
            ['header', new MenuItem('account', '/account', 20, true)],
            ['header', new MenuItem('ranking', '/ranking', 30)],
            ['header', new MenuItem('downloads', '/downloads', 40)],
            ['header', new MenuItem('about', '/about', 60)],
            ['ranking', new MenuItem('character', '/ranking/character', 10)],
            ['ranking', new MenuItem('guild', '/ranking/guild', 20)],
            ['account.user', new MenuItem('information', '/account/information', 10, true)],
            ['account.user', new MenuItem('changepass', '/account/changepass', 20, true)],
            ['account.character', new MenuItem('reset', '/account/reset', 10, true)],
            ['account.character', new MenuItem('addstats', '/account/addstats', 20, true)],
            ['account.character', new MenuItem('teleport', '/account/teleport', 30, true)],
            ['admin', new MenuItem('dashboard', 'dashboard', 10, false, $adminLabel('dashboard', 'Dashboard'))],
            ['admin', new MenuItem('modules', 'modules', 20, false, $adminLabel('modules', 'Modules'))],
            ['admin', new MenuItem('downloads', 'settings/pages/downloads', 25, false, $adminLabel('downloads', 'Downloads'))],
            ['admin', new MenuItem('news', 'settings/pages/main', 27, false, $adminLabel('news', 'News'))],
            ['admin', new MenuItem('settings', 'settings/general', 30, false, $adminLabel('settings', 'Settings'))],
            ['admin.settings', new MenuItem('settings.general', 'settings/general', 10, false, $adminLabel('general', 'General'))],
            ['admin.settings', new MenuItem('settings.openmu', 'settings/openmu', 20, false, $adminLabel('openmu', 'OpenMU'))],
            ['admin.settings', new MenuItem('settings.pages', 'settings/pages/main', 30, false, $adminLabel('pages', 'Pages'))],
            ['admin.settings', new MenuItem('settings.blocks', 'settings/blocks', 40, false, $adminLabel('blocks', 'Sidebar blocks'))],
            ['admin.settings', new MenuItem('settings.cache', 'settings/cache', 50, false, $adminLabel('cache', 'Cache'))],
            ['admin.settings', new MenuItem('settings.languages', 'settings/languages', 60, false, $adminLabel('languages', 'Languages'))],
            ['admin.settings', new MenuItem('settings.scheduler', 'settings/scheduler', 70, false, $adminLabel('scheduler', 'Scheduler'))],
            ['admin.settings', new MenuItem('settings.access', 'settings/access', 80, false, $adminLabel('access', 'Access'))],
        ] as [$group, $item]) {
            $menus->register('core', $group, $item);
        }
    }

    private function registerCoreApi(ApiRegistry $api): void
    {
        $api->register('core', new ApiRoute('guildmark', ['GET'], '/api/guildmark', GuildMark::class, false, 3600));
    }

    private function registerCoreTemplates(TemplateRegistry $templates, Paths $paths, string $template): void
    {
        $templates->register('core', 'system', $paths->systemTemplates());

        $pages = $paths->activeTemplatePages($template);
        if (is_dir($pages)) {
            $templates->register('core', 'pages', $pages);
        }

        $ranking = $pages . 'Ranking' . DIRECTORY_SEPARATOR;
        if (is_dir($ranking)) {
            $templates->register('core', 'ranking', $ranking);
        }

        $account = $pages . 'Account' . DIRECTORY_SEPARATOR;
        if (is_dir($account)) {
            $templates->register('core', 'account', $account);
        }
    }

    private function registerCoreBlocks(BlockRegistry $blocks): void
    {
        $blocks->register('core', 'accountMenu', new AccountMenuBlock());
        $blocks->register('core', 'serverInfo', new ServerInfoBlock());
        $blocks->register('core', 'siginForm', new SignInFormBlock());
        $blocks->register('core', 'rankingInfo', new RankingInfoBlock());
    }

    private function registerCoreAssets(AssetRegistry $assets, Paths $paths, string $template): void
    {
        $assets->register('core', 'system', $paths->systemAssets());

        $themeAssets = $paths->activeTemplate($template) . 'Assets' . DIRECTORY_SEPARATOR;
        if (is_dir($themeAssets)) {
            $assets->register('core', 'theme', $themeAssets);
        }
    }

    private function handleFailure(\Throwable $throwable, ?Translator $translator = null): Response
    {
        error_log(sprintf('[MyOpenMuWeb] %s: %s', $throwable::class, $throwable->getMessage()));

        return new Response(
            $translator === null ? 'Internal server error.' : (string) $translator->get('http.internalServerError', 'Internal server error.'),
            500,
            [
                'Content-Type' => 'text/plain; charset=UTF-8',
                'Cache-Control' => 'no-store',
            ]
        );
    }
}
