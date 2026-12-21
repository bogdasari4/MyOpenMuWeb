<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Registry;

use App\Core\ApplicationContext;
use App\Core\Routing\RouteMatch;
use App\Core\View\BlockProvider;

final class BlockRegistry
{
    /** @var array<string, BlockProvider> */
    private array $providers = [];
    /** @var array<string, string> */
    private array $owners = [];

    public function register(string $owner, string $name, BlockProvider $provider): void
    {
        RegistryOwner::assert($owner);
        if ($name === '') {
            throw new \InvalidArgumentException('Block name cannot be empty.');
        }
        if (isset($this->providers[$name])) {
            throw new \LogicException('Duplicate block: ' . $name);
        }

        $this->providers[$name] = $provider;
        $this->owners[$name] = $owner;
    }

    public function has(string $name): bool
    {
        return isset($this->providers[$name]);
    }

    public function ownerOf(string $name): ?string
    {
        return $this->owners[$name] ?? null;
    }

    public function data(string $name, ApplicationContext $app, ?RouteMatch $route, array $config): mixed
    {
        $provider = $this->providers[$name] ?? null;
        if ($provider === null) {
            throw new \LogicException('Unknown block: ' . $name);
        }

        return $provider->data($app, $route, $config);
    }

    public function removeOwner(string $owner): void
    {
        foreach ($this->owners as $name => $registeredOwner) {
            if ($registeredOwner === $owner) {
                unset($this->providers[$name], $this->owners[$name]);
            }
        }
    }
}
