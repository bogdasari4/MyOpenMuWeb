<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Adapter;

use App\Core\ApplicationContext;
use App\Core\Cache\CacheStore;
use App\Core\Http\RedirectException;
use App\Core\Routing\RouteMatch;

abstract class PageAdapter
{
    public function __construct(
        protected ApplicationContext $app,
        protected ?array $config,
        protected RouteMatch $route
    ) {
    }

    abstract public function getInfo(): array;

    final protected function pageConfig(): array
    {
        if ($this->config === null) {
            throw new \LogicException('Page configuration is unavailable for this route.');
        }

        return $this->config;
    }

    final protected function cache(?array $config = null): CacheStore
    {
        return $this->app->cache->create($config ?? $this->pageConfig());
    }

    final protected function requireUser(string $redirect = '/sigin'): array
    {
        $user = $this->app->session->user();
        if ($user === null) {
            $this->redirect($redirect);
        }

        return $user;
    }

    final protected function requireSelectedCharacter(string $redirect = '/account'): array
    {
        $character = $this->app->session->selectedCharacter();
        if ($character === null) {
            $this->redirect($redirect);
        }

        return $character;
    }

    final protected function text(string $path, mixed $default = null): mixed
    {
        return $this->app->translator->get($path, $default);
    }

    final protected function redirect(string $location = '/', int $status = 302): never
    {
        throw new RedirectException($location, $status);
    }

    final protected function parameter(string $name, mixed $default = null): mixed
    {
        return $this->route->parameter($name, $default);
    }
}
