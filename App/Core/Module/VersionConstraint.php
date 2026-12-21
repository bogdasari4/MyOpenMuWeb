<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Module;

final class VersionConstraint
{
    public static function assert(string $constraint): void
    {
        self::parse($constraint);
    }

    public static function matches(string $version, string $constraint): bool
    {
        self::assertSemanticVersion($version);
        $groups = self::parse($constraint);

        foreach ($groups as $test) {
            if (!self::matchesTest($version, $test)) {
                return false;
            }
        }

        return true;
    }

    /** @return list<array{operator:string,version:string,upper:?string}> */
    private static function parse(string $constraint): array
    {
        $constraint = trim($constraint);
        if ($constraint === '') {
            throw new \InvalidArgumentException('Dependency version constraint cannot be empty.');
        }
        if ($constraint === '*') {
            return [['operator' => '*', 'version' => '0.0.0', 'upper' => null]];
        }

        $parts = preg_split('/\s+/', $constraint);
        if (!is_array($parts) || $parts === []) {
            throw new \InvalidArgumentException('Invalid dependency version constraint: ' . $constraint);
        }

        $tests = [];
        foreach ($parts as $part) {
            if ($part === '') {
                continue;
            }

            if (preg_match('/^(\^|~)([0-9]+(?:\.[0-9]+){1,2})$/', $part, $match) === 1) {
                [$base, $components] = self::normalizePartial($match[2]);
                $tests[] = [
                    'operator' => $match[1],
                    'version' => $base,
                    'upper' => $match[1] === '^' ? self::caretUpper($base) : self::tildeUpper($base, $components),
                ];
                continue;
            }

            if (preg_match('/^(>=|<=|>|<|=)([0-9]+(?:\.[0-9]+){1,2})$/', $part, $match) === 1) {
                [$base] = self::normalizePartial($match[2]);
                $tests[] = ['operator' => $match[1], 'version' => $base, 'upper' => null];
                continue;
            }

            if (preg_match('/^(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)(?:-[0-9A-Za-z.-]+)?(?:\+[0-9A-Za-z.-]+)?$/', $part) === 1) {
                $tests[] = ['operator' => '=', 'version' => $part, 'upper' => null];
                continue;
            }

            throw new \InvalidArgumentException('Unsupported dependency version constraint: ' . $constraint);
        }

        if ($tests === []) {
            throw new \InvalidArgumentException('Invalid dependency version constraint: ' . $constraint);
        }

        return $tests;
    }

    /** @param array{operator:string,version:string,upper:?string} $test */
    private static function matchesTest(string $version, array $test): bool
    {
        return match ($test['operator']) {
            '*' => true,
            '=' => version_compare($version, $test['version'], '=='),
            '>' => version_compare($version, $test['version'], '>'),
            '>=' => version_compare($version, $test['version'], '>='),
            '<' => version_compare($version, $test['version'], '<'),
            '<=' => version_compare($version, $test['version'], '<='),
            '^', '~' => version_compare($version, $test['version'], '>=')
                && $test['upper'] !== null
                && version_compare($version, $test['upper'], '<'),
            default => false,
        };
    }

    /** @return array{0:string,1:int} */
    private static function normalizePartial(string $version): array
    {
        $parts = array_map('intval', explode('.', $version));
        $count = count($parts);
        while (count($parts) < 3) {
            $parts[] = 0;
        }

        return [implode('.', $parts), $count];
    }

    private static function caretUpper(string $version): string
    {
        [$major, $minor, $patch] = array_map('intval', explode('.', $version));
        if ($major > 0) {
            return ($major + 1) . '.0.0';
        }
        if ($minor > 0) {
            return '0.' . ($minor + 1) . '.0';
        }
        return '0.0.' . ($patch + 1);
    }

    private static function tildeUpper(string $version, int $components): string
    {
        [$major, $minor] = array_map('intval', array_slice(explode('.', $version), 0, 2));
        if ($components < 2) {
            return ($major + 1) . '.0.0';
        }
        return $major . '.' . ($minor + 1) . '.0';
    }

    private static function assertSemanticVersion(string $version): void
    {
        if (preg_match('/^(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)(?:-[0-9A-Za-z.-]+)?(?:\+[0-9A-Za-z.-]+)?$/', $version) !== 1) {
            throw new \InvalidArgumentException('Invalid semantic version: ' . $version);
        }
    }
}
