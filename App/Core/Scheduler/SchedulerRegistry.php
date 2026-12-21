<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Scheduler;

use App\Core\Registry\RegistryOwner;

final class SchedulerRegistry
{
    /** @var array<string, ScheduledTask> */
    private array $tasks = [];
    /** @var array<string, string> */
    private array $owners = [];

    public function register(string $owner, ScheduledTask $task): void
    {
        RegistryOwner::assert($owner);
        if (isset($this->tasks[$task->id])) {
            throw new \LogicException('Duplicate scheduled task: ' . $task->id);
        }

        $this->tasks[$task->id] = $task;
        $this->owners[$task->id] = $owner;
    }

    /** @return list<array{owner:string,task:ScheduledTask}> */
    public function all(): array
    {
        $result = [];
        foreach ($this->tasks as $id => $task) {
            $result[] = ['owner' => $this->owners[$id], 'task' => $task];
        }
        return $result;
    }

    public function ownerOf(string $id): ?string
    {
        return $this->owners[$id] ?? null;
    }

    public function removeOwner(string $owner): void
    {
        foreach ($this->owners as $id => $registeredOwner) {
            if ($registeredOwner === $owner) {
                unset($this->owners[$id], $this->tasks[$id]);
            }
        }
    }
}
