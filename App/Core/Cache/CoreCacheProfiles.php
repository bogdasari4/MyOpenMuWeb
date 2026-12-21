<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Cache;

final class CoreCacheProfiles
{
    public static function page(string $name, array $policy): array
    {
        return match ($name) {
            'main' => self::node('page', 'main', ['setName' => 'cache.main'], $policy),
            'ranking' => [
                'character' => self::node('page', 'ranking.character', [
                    'subdir' => 'Ranking',
                    'setName' => 'cache.character.full',
                ], $policy),
                'guild' => self::node('page', 'ranking.guild', [
                    'subdir' => 'Ranking',
                    'setName' => 'cache.guild',
                ], $policy),
            ],
            'about' => self::node('page', 'about', ['setName' => 'cache.about'], $policy),
            'character' => self::node('page', 'character', [
                'subdir' => 'character',
                'setName' => 'cache.%s',
            ], $policy),
            'guild' => self::node('page', 'guild', [
                'subdir' => 'guild',
                'setName' => 'cache.%s',
            ], $policy),
            default => [],
        };
    }

    public static function block(string $name, array $policy): array
    {
        return match ($name) {
            'serverInfo' => self::node('block', 'serverInfo', ['setName' => 'cache.server'], $policy),
            'rankingInfo' => self::node('block', 'rankingInfo', [
                'subdir' => 'Ranking',
                'setName' => 'cache.character.sidebar',
            ], $policy),
            default => [],
        };
    }

    private static function node(string $scope, string $id, array $cache, array $policy): array
    {
        $key = $scope === 'page' ? 'pageLifetime' : 'blockLifetime';
        $lifetimes = $policy[$key] ?? [];
        if (is_array($lifetimes) && array_key_exists($id, $lifetimes)) {
            $lifetime = $lifetimes[$id];
            if (!is_int($lifetime) || $lifetime < 0) {
                throw new \RuntimeException(sprintf('Invalid %s cache lifetime for %s.', $scope, $id));
            }
            $cache['lifetime'] = $lifetime;
        }

        return ['cache' => $cache];
    }
}
