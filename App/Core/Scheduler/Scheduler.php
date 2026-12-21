<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Scheduler;

final class Scheduler
{
    private const SCHEMA = 1;
    private const DRIVERS = ['request', 'cron'];

    public function __construct(
        private readonly SchedulerRegistry $registry,
        private readonly string $stateFile,
        private readonly string $lockFile
    ) {
    }

    /**
     * @return array{driver:string,locked:bool,error:?string,executed:list<array{id:string,success:bool,error:?string}>}
     */
    public function runDue(string $driver): array
    {
        if (!in_array($driver, self::DRIVERS, true)) {
            throw new \InvalidArgumentException('Unknown scheduler driver: ' . $driver);
        }

        $result = ['driver' => $driver, 'locked' => false, 'error' => null, 'executed' => []];

        try {
            $this->ensureDirectory();
            $lock = fopen($this->lockFile, 'c+');
            if ($lock === false) {
                throw new \RuntimeException('Unable to open scheduler lock file.');
            }
        } catch (\Throwable $throwable) {
            $result['error'] = $throwable->getMessage();
            return $result;
        }

        try {
            if (!flock($lock, LOCK_EX | LOCK_NB)) {
                $result['locked'] = true;
                return $result;
            }

            try {
                $state = $this->readState();
                $now = time();
                $state['heartbeat'][$driver] = $now;
                $this->writeState($state);

                foreach ($this->registry->all() as $registered) {
                    $task = $registered['task'];
                    $taskState = $state['tasks'][$task->id] ?? [
                        'lastAttempt' => null,
                        'lastSuccess' => null,
                        'lastError' => null,
                    ];

                    $lastAttempt = is_int($taskState['lastAttempt'] ?? null) ? $taskState['lastAttempt'] : null;
                    if ($lastAttempt !== null && ($now - $lastAttempt) < $task->intervalSeconds) {
                        continue;
                    }

                    $taskState['lastAttempt'] = $now;
                    $state['tasks'][$task->id] = $taskState;
                    $this->writeState($state);

                    try {
                        $task->run();
                        $taskState['lastSuccess'] = time();
                        $taskState['lastError'] = null;
                        $result['executed'][] = ['id' => $task->id, 'success' => true, 'error' => null];
                    } catch (\Throwable $throwable) {
                        $taskState['lastError'] = $throwable->getMessage();
                        $result['executed'][] = ['id' => $task->id, 'success' => false, 'error' => $throwable->getMessage()];
                    }

                    $state['tasks'][$task->id] = $taskState;
                    $this->writeState($state);
                }
            } catch (\Throwable $throwable) {
                $result['error'] = $throwable->getMessage();
            }

            return $result;
        } finally {
            @flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /**
     * @return array{error:?string,heartbeat:array{request:?int,cron:?int},tasks:list<array{id:string,owner:string,intervalSeconds:int,lastAttempt:?int,lastSuccess:?int,lastError:?string}>}
     */
    public function status(): array
    {
        try {
            $state = $this->readState();
        } catch (\Throwable $throwable) {
            return [
                'error' => $throwable->getMessage(),
                'heartbeat' => ['request' => null, 'cron' => null],
                'tasks' => [],
            ];
        }

        $tasks = [];
        foreach ($this->registry->all() as $registered) {
            $task = $registered['task'];
            $taskState = $state['tasks'][$task->id] ?? [];
            $tasks[] = [
                'id' => $task->id,
                'owner' => $registered['owner'],
                'intervalSeconds' => $task->intervalSeconds,
                'lastAttempt' => is_int($taskState['lastAttempt'] ?? null) ? $taskState['lastAttempt'] : null,
                'lastSuccess' => is_int($taskState['lastSuccess'] ?? null) ? $taskState['lastSuccess'] : null,
                'lastError' => is_string($taskState['lastError'] ?? null) ? $taskState['lastError'] : null,
            ];
        }

        return [
            'error' => null,
            'heartbeat' => [
                'request' => is_int($state['heartbeat']['request'] ?? null) ? $state['heartbeat']['request'] : null,
                'cron' => is_int($state['heartbeat']['cron'] ?? null) ? $state['heartbeat']['cron'] : null,
            ],
            'tasks' => $tasks,
        ];
    }

    private function ensureDirectory(): void
    {
        $directory = dirname($this->stateFile);
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new \RuntimeException('Unable to create scheduler runtime directory.');
        }
    }

    private function readState(): array
    {
        if (!is_file($this->stateFile)) {
            return $this->emptyState();
        }

        $contents = file_get_contents($this->stateFile);
        if ($contents === false) {
            throw new \RuntimeException('Unable to read scheduler state.');
        }

        try {
            $decoded = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new \RuntimeException('Invalid scheduler state JSON.', 0, $exception);
        }

        if (!is_array($decoded)
            || ($decoded['schema'] ?? null) !== self::SCHEMA
            || !is_array($decoded['heartbeat'] ?? null)
            || !is_array($decoded['tasks'] ?? null)) {
            throw new \RuntimeException('Unsupported or invalid scheduler state schema.');
        }

        return $decoded;
    }

    private function writeState(array $state): void
    {
        $payload = json_encode(
            $state,
            JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        ) . PHP_EOL;
        $temporary = $this->stateFile . '.tmp.' . bin2hex(random_bytes(6));

        try {
            if (file_put_contents($temporary, $payload, LOCK_EX) === false || !@rename($temporary, $this->stateFile)) {
                throw new \RuntimeException('Unable to replace scheduler state atomically.');
            }
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }

    private function emptyState(): array
    {
        return [
            'schema' => self::SCHEMA,
            'heartbeat' => ['request' => null, 'cron' => null],
            'tasks' => [],
        ];
    }
}
