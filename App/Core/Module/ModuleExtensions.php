<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Module;

use App\Core\Event\EventDispatcher;
use App\Core\Registry\{ApiRegistry, ApiRoute, AssetRegistry, BlockRegistry, ConfigRegistry, MenuItem, MenuRegistry, RouteRegistry, TranslationRegistry};
use App\Core\Routing\Route;
use App\Core\Scheduler\{ScheduledTask, SchedulerRegistry};
use App\Core\Template\TemplateRegistry;
use App\Core\View\BlockProvider;

final readonly class ModuleExtensions
{
    public function __construct(
        private string $owner,
        private string $templateRoot,
        private string $assetRoot,
        private RouteRegistry $routes,
        private MenuRegistry $menus,
        private ApiRegistry $api,
        private TemplateRegistry $templates,
        private BlockRegistry $blocks,
        private ConfigRegistry $config,
        private TranslationRegistry $translations,
        private AssetRegistry $assets,
        private EventDispatcher $events,
        private SchedulerRegistry $scheduledTasks,
        private ModuleServiceRegistry $services
    ) {
        ModuleId::assertExternal($this->owner);
    }

    public function route(Route $route): void
    {
        $this->assertOwnedIdentifier($route->name, 'route');
        $this->routes->register($this->owner, $route);
    }

    public function menu(string $group, MenuItem $item): void
    {
        $this->assertOwnedIdentifier($item->id, 'menu item');
        $this->menus->register($this->owner, $group, $item);
    }

    public function api(ApiRoute $route): void
    {
        $this->assertOwnedIdentifier($route->name, 'API route');
        $this->api->register($this->owner, $route);
    }

    public function templates(bool $prepend = false): void
    {
        $this->templates->register($this->owner, $this->owner, $this->templateRoot, $prepend);
    }

    public function block(string $name, BlockProvider $provider): void
    {
        $this->assertOwnedIdentifier($name, 'block');
        $this->blocks->register($this->owner, $name, $provider);
    }

    public function config(array $defaults): void
    {
        $this->config->register($this->owner, $this->owner, $defaults);
    }

    public function translations(int $languageCode, array $messages): void
    {
        $this->translations->register($this->owner, $this->owner, $languageCode, $messages);
    }

    public function assets(): void
    {
        $this->assets->register($this->owner, $this->owner, $this->assetRoot);
    }

    public function listen(string $event, string $listenerId, callable $listener, int $priority = 0): void
    {
        $this->events->listen($this->owner, $event, $listenerId, $listener, $priority);
    }

    public function schedule(ScheduledTask $task): void
    {
        $this->assertOwnedIdentifier($task->id, 'scheduled task');
        $this->scheduledTasks->register($this->owner, $task);
    }

    public function provide(string $name, object $service): void
    {
        $this->services->register($this->owner, $name, $service);
    }

    public function rollback(): void
    {
        $this->routes->removeOwner($this->owner);
        $this->menus->removeOwner($this->owner);
        $this->api->removeOwner($this->owner);
        $this->templates->removeOwner($this->owner);
        $this->blocks->removeOwner($this->owner);
        $this->config->removeOwner($this->owner);
        $this->translations->removeOwner($this->owner);
        $this->assets->removeOwner($this->owner);
        $this->events->removeOwner($this->owner);
        $this->scheduledTasks->removeOwner($this->owner);
        $this->services->removeOwner($this->owner);
    }

    private function assertOwnedIdentifier(string $identifier, string $label): void
    {
        if ($identifier !== $this->owner && !str_starts_with($identifier, $this->owner . '.')) {
            throw new \InvalidArgumentException(sprintf(
                'Module %s %s must use its reserved namespace %s.*.',
                $this->owner,
                $label,
                $this->owner
            ));
        }
    }
}
