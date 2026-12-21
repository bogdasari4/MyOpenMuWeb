<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Registry;

final class MenuRegistry
{
    /** @var array<string, array<string, MenuItem>> */
    private array $groups = [];
    /** @var array<string, array<string, string>> */
    private array $owners = [];

    public function register(string $owner, string $group, MenuItem $item): void
    {
        RegistryOwner::assert($owner);
        if ($group === '') {
            throw new \InvalidArgumentException('Menu group cannot be empty.');
        }
        if (isset($this->groups[$group][$item->id])) {
            throw new \LogicException(sprintf('Duplicate menu item: %s/%s', $group, $item->id));
        }

        $this->groups[$group][$item->id] = $item;
        $this->owners[$group][$item->id] = $owner;
    }

    public function items(string $group, bool $authenticated): array
    {
        $items = $this->groups[$group] ?? [];
        uasort($items, static fn(MenuItem $left, MenuItem $right): int => $left->position <=> $right->position);

        $result = [];
        foreach ($items as $id => $item) {
            if ($item->requiresLogin && !$authenticated) {
                continue;
            }
            $result[$id] = $item->toArray();
        }

        return $result;
    }

    public function groups(string $prefix, bool $authenticated): array
    {
        $result = [];
        foreach (array_keys($this->groups) as $group) {
            if ($group === $prefix || str_starts_with($group, $prefix . '.')) {
                $result[$group] = $this->items($group, $authenticated);
            }
        }
        ksort($result);
        return $result;
    }

    public function ownerOf(string $group, string $id): ?string
    {
        return $this->owners[$group][$id] ?? null;
    }

    public function removeOwner(string $owner): void
    {
        foreach ($this->owners as $group => $items) {
            foreach ($items as $id => $registeredOwner) {
                if ($registeredOwner === $owner) {
                    unset($this->groups[$group][$id], $this->owners[$group][$id]);
                }
            }
            if (($this->groups[$group] ?? []) === []) {
                unset($this->groups[$group], $this->owners[$group]);
            }
        }
    }
}
