<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Event;

use App\Core\Registry\RegistryOwner;

final class EventDispatcher
{
    public const CORE_BOOTED = 'core.booted';
    public const HTTP_REQUEST = 'core.http.request';
    public const HTTP_RESPONSE = 'core.http.response';
    public const WEB_ROUTE_MATCHED = 'core.web.route.matched';
    public const API_ROUTE_MATCHED = 'core.api.route.matched';
    /** @var array<string, array<string, array{owner:string,id:string,priority:int,sequence:int,listener:callable}>> */
    private array $listeners = [];
    private int $sequence = 0;

    public function listen(string $owner, string $event, string $listenerId, callable $listener, int $priority = 0): void
    {
        RegistryOwner::assert($owner);
        $event = trim($event);
        $listenerId = trim($listenerId);
        if ($event === '') {
            throw new \InvalidArgumentException('Event name cannot be empty.');
        }
        if ($listenerId === '') {
            throw new \InvalidArgumentException('Listener id cannot be empty.');
        }

        $key = $owner . ':' . $listenerId;
        if (isset($this->listeners[$event][$key])) {
            throw new \LogicException(sprintf('Duplicate event listener: %s/%s/%s', $event, $owner, $listenerId));
        }

        $this->listeners[$event][$key] = [
            'owner' => $owner,
            'id' => $listenerId,
            'priority' => $priority,
            'sequence' => $this->sequence++,
            'listener' => $listener,
        ];
    }

    public function dispatch(string $event, mixed $payload = null): void
    {
        $listeners = array_values($this->listeners[$event] ?? []);
        usort($listeners, static function (array $left, array $right): int {
            $priority = $right['priority'] <=> $left['priority'];
            return $priority !== 0 ? $priority : $left['sequence'] <=> $right['sequence'];
        });

        foreach ($listeners as $listener) {
            ($listener['listener'])($payload);
        }
    }

    public function has(string $event, string $owner, string $listenerId): bool
    {
        return isset($this->listeners[$event][$owner . ':' . $listenerId]);
    }

    public function removeOwner(string $owner): void
    {
        foreach ($this->listeners as $event => $listeners) {
            foreach ($listeners as $key => $listener) {
                if ($listener['owner'] === $owner) {
                    unset($this->listeners[$event][$key]);
                }
            }
            if (($this->listeners[$event] ?? []) === []) {
                unset($this->listeners[$event]);
            }
        }
    }
}
