<?php
/**
 * MyOpenMuWeb example
 * SPDX-License-Identifier: GPL-3.0-only
 */
declare(strict_types=1);
namespace MyOpenMuWeb\Example;
use App\Core\Module\{ModuleContext, ModuleInterface, ModuleLifecycleContext};
use App\Core\Routing\{Route, RouteMatch};
use App\Core\Registry\{MenuItem, ApiRoute};
use App\Core\Event\EventDispatcher;
use App\Core\Http\{Request, Response};
use App\Core\ApplicationContext;
use App\Core\Scheduler\ScheduledTask;
use MyOpenMuWeb\Wallet\Contract\WalletInterface;

final class ExampleModule implements ModuleInterface
{
    public const ID = 'myopenmuweb.example';
    public function id(): string { return self::ID; }
    public function coreApiVersion(): int { return 3; }
    public function register(ModuleContext $context): void
    {
        $ext = $context->extensions();
        $ext->config(['limit' => 10]);
        $ext->translations(45, Labels::english());
        $ext->translations(570, Labels::russian());
        $ext->templates();
        $ext->assets();
        $service = new NoticeService($context->database(), $context->table('Item'));
        $ext->provide('notices', $service);
        $ext->block(self::ID . '.summary', new SummaryBlock($service));
        $label = (string) $context->translator()->get('title', 'Notices', self::ID);
        $ext->menu('ranking', new MenuItem(self::ID . '.ranking', '/example', 90, false, $label));
        $ext->menu('account.user', new MenuItem(self::ID . '.account', '/account/example', 90, true, $label));
        $ext->menu('account.character', new MenuItem(self::ID . '.character', '/account/example-character', 90, true, $label));
        $ext->menu('admin.extensions', new MenuItem(self::ID, 'example', 90, false, $label));
        // Header requires the theme fallback described in the Wiki; opt in only after adding it.
        // $ext->menu('header', new MenuItem(self::ID . '.header', '/example', 90, false, $label));
        $ext->route(new Route(self::ID . '.public', ['GET', 'HEAD'], '/example', Route::PAGE,
            PublicPage::class, 'example', templateName: 'Public.html', templateNamespace: self::ID));
        foreach (['account' => '/account/example', 'character' => '/account/example-character'] as $name => $path) {
            $ext->route(new Route(self::ID . '.' . $name, ['GET', 'HEAD'], $path, Route::PAGE,
                \App\Pages\Account::class, 'account', self::ID . '.' . $name, AccountPage::class,
                'Account.html', self::ID));
        }
        $ext->route(new Route(self::ID . '.admin', ['GET', 'HEAD'], $context->adminPath('example'), Route::PAGE,
            AdminScreen::class, 'admin', templateName: 'Admin.html', templateNamespace: self::ID, standalone: true));
        $ext->route(new Route(self::ID . '.save', ['POST'], $context->adminPath('example/save'), Route::ACTION, AdminAction::class));
        $ext->api(new ApiRoute(self::ID . '.status', ['GET', 'HEAD'], '/api/example/status', StatusApi::class));

        // Refresh a non-sensitive aggregate cache; do not mutate player data or award currency.
        $ext->schedule(new ScheduledTask(self::ID . '.refresh', 60, static function () use ($context, $service): void {
            $context->cache()->create(SummaryBlock::cacheConfig())->get(static fn(array $config): int => $service->count());
        }));
        $wallet = $context->optionalService('myopenmuweb.wallet', 'wallet', WalletInterface::class);
        $booted = false; $demo = false; $matched = '';
        $ext->listen(EventDispatcher::CORE_BOOTED, 'boot', static function (ApplicationContext $app) use (&$booted): void { $booted = true; });
        $ext->listen(EventDispatcher::HTTP_REQUEST, 'request', static function (Request $request) use (&$demo): void {
            $demo = in_array($request->path(), ['/example', '/api/example/status'], true);
        });
        $ext->listen(EventDispatcher::WEB_ROUTE_MATCHED, 'web', static function (RouteMatch $match) use (&$matched): void {
            if ($match->route->name === self::ID . '.public') { $matched = 'web'; }
        });
        $ext->listen(EventDispatcher::API_ROUTE_MATCHED, 'api', static function (ApiRoute $route) use (&$matched): void {
            if ($route->name === self::ID . '.status') { $matched = 'api'; }
        });
        $ext->listen(EventDispatcher::HTTP_RESPONSE, 'response', static function (Response $response) use (&$booted, &$demo, &$matched, $wallet): void {
            if ($booted && $demo && $matched !== '') {
                $response->setHeader('X-Example-Route', $matched);
                $response->setHeader('X-Example-Wallet', $wallet === null ? 'unavailable' : 'available');
            }
        });
    }
    public function activate(ModuleLifecycleContext $context): void { /* Migrations precede activation. No seed data required. */ }
    public function deactivate(ModuleLifecycleContext $context): void { /* Preserve data; Core unregisters extensions. */ }
}
