<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Security;

final class RateLimiter
{
    public function __construct(private readonly string $directory)
    {
    }

    public function consume(string $scope, string $identity, int $limit, int $windowSeconds): int
    {
        if ($limit < 1 || $windowSeconds < 1) {
            throw new \InvalidArgumentException('Rate limit and window must be positive.');
        }

        $directory = rtrim($this->directory, '/\\') . DIRECTORY_SEPARATOR;
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new \RuntimeException('Unable to create rate-limit directory.');
        }

        $key = hash('sha256', $scope . "\0" . $identity);
        $file = $directory . $key . '.json';
        $handle = fopen($file, 'c+b');
        if ($handle === false) {
            throw new \RuntimeException('Unable to open rate-limit state.');
        }

        try {
            if (!flock($handle, LOCK_EX)) {
                throw new \RuntimeException('Unable to lock rate-limit state.');
            }

            rewind($handle);
            $raw = stream_get_contents($handle);
            $state = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
            $now = time();
            $startedAt = is_array($state) && is_int($state['startedAt'] ?? null) ? $state['startedAt'] : $now;
            $count = is_array($state) && is_int($state['count'] ?? null) ? $state['count'] : 0;

            if ($startedAt + $windowSeconds <= $now) {
                $startedAt = $now;
                $count = 0;
            }

            if ($count >= $limit) {
                return max(1, ($startedAt + $windowSeconds) - $now);
            }

            ++$count;
            $encoded = json_encode(['startedAt' => $startedAt, 'count' => $count], JSON_THROW_ON_ERROR);
            ftruncate($handle, 0);
            rewind($handle);
            if (fwrite($handle, $encoded) === false || !fflush($handle)) {
                throw new \RuntimeException('Unable to persist rate-limit state.');
            }

            return 0;
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    public function reset(string $scope, string $identity): void
    {
        $directory = rtrim($this->directory, '/\\') . DIRECTORY_SEPARATOR;
        if (!is_dir($directory)) {
            return;
        }

        $file = $directory . hash('sha256', $scope . "\0" . $identity) . '.json';
        $handle = fopen($file, 'c+b');
        if ($handle === false) {
            throw new \RuntimeException('Unable to open rate-limit state.');
        }

        try {
            if (!flock($handle, LOCK_EX)) {
                throw new \RuntimeException('Unable to lock rate-limit state.');
            }

            if (!ftruncate($handle, 0) || !fflush($handle)) {
                throw new \RuntimeException('Unable to clear rate-limit state.');
            }
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }
}
