<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Scheduler;

final class ScheduledTask
{
    private \Closure $handler;

    public function __construct(
        public readonly string $id,
        public readonly int $intervalSeconds,
        callable $handler
    ) {
        if (trim($this->id) === '') {
            throw new \InvalidArgumentException('Scheduled task id cannot be empty.');
        }
        if ($this->intervalSeconds < 1) {
            throw new \InvalidArgumentException('Scheduled task interval must be at least one second.');
        }

        $this->handler = \Closure::fromCallable($handler);
    }

    public function run(): void
    {
        ($this->handler)();
    }
}
