<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Module;

final readonly class ModuleDependencyResolver
{
    public function __construct(private ModuleRegistry $registry)
    {
    }

    public function assertCanEnable(string $id): void
    {
        $record = $this->requireRecord($id);
        $manifest = ModuleManifest::fromArray($record['manifest']);
        foreach ($this->registry->all() as $otherId => $otherRecord) {
            if ($otherId === $id || $otherRecord['state'] !== ModuleRegistry::STATE_ENABLED) {
                continue;
            }
            $otherManifest = ModuleManifest::fromArray($otherRecord['manifest']);
            if (self::namespacesOverlap($manifest->autoloadNamespace, $otherManifest->autoloadNamespace)) {
                throw new \LogicException(sprintf(
                    'Module autoload namespace %s overlaps enabled module %s namespace %s.',
                    $manifest->autoloadNamespace,
                    $otherId,
                    $otherManifest->autoloadNamespace
                ));
            }
        }

        foreach ($manifest->dependencies as $dependencyId => $constraint) {
            $dependency = $this->registry->get($dependencyId);
            if ($dependency === null) {
                throw new \LogicException(sprintf('Required dependency %s is not installed for module %s.', $dependencyId, $id));
            }
            if ($dependency['state'] !== ModuleRegistry::STATE_ENABLED) {
                throw new \LogicException(sprintf('Required dependency %s is not enabled for module %s.', $dependencyId, $id));
            }
            $dependencyManifest = ModuleManifest::fromArray($dependency['manifest']);
            if (!VersionConstraint::matches($dependencyManifest->version, $constraint)) {
                throw new \LogicException(sprintf(
                    'Required dependency %s version %s does not satisfy %s for module %s.',
                    $dependencyId,
                    $dependencyManifest->version,
                    $constraint,
                    $id
                ));
            }
        }
    }

    public function assertCanDisable(string $id): void
    {
        $dependents = $this->enabledDependents($id);
        if ($dependents !== []) {
            throw new \LogicException(sprintf('Enabled module %s is required by: %s.', $id, implode(', ', $dependents)));
        }
    }

    public function assertCanReplace(string $id, ModuleManifest $candidate): void
    {
        ModuleId::assertExternal($id);
        if ($candidate->id !== $id) {
            throw new \LogicException(sprintf('Update package id %s does not match installed module %s.', $candidate->id, $id));
        }

        $this->requireRecord($id);
        foreach ($candidate->dependencies as $dependencyId => $constraint) {
            $dependency = $this->registry->get($dependencyId);
            if ($dependency === null) {
                throw new \LogicException(sprintf('Required dependency %s is not installed for candidate module %s.', $dependencyId, $id));
            }
            if (in_array($dependency['state'], [ModuleRegistry::STATE_INCOMPATIBLE, ModuleRegistry::STATE_BROKEN], true)) {
                throw new \LogicException(sprintf('Required dependency %s is not usable for candidate module %s.', $dependencyId, $id));
            }
            $dependencyManifest = ModuleManifest::fromArray($dependency['manifest']);
            if (!VersionConstraint::matches($dependencyManifest->version, $constraint)) {
                throw new \LogicException(sprintf(
                    'Required dependency %s version %s does not satisfy %s for candidate module %s.',
                    $dependencyId,
                    $dependencyManifest->version,
                    $constraint,
                    $id
                ));
            }
        }

        foreach ($this->registry->all() as $otherId => $record) {
            if ($otherId === $id) {
                continue;
            }
            $manifest = ModuleManifest::fromArray($record['manifest']);
            $constraint = $manifest->dependencies[$id] ?? null;
            if ($constraint !== null && !VersionConstraint::matches($candidate->version, $constraint)) {
                throw new \LogicException(sprintf(
                    'Candidate module %s version %s would break installed dependent %s constraint %s.',
                    $id,
                    $candidate->version,
                    $otherId,
                    $constraint
                ));
            }
        }
    }


    public function isOptionalDependencyAvailable(string $consumerId, string $dependencyId): bool
    {
        $consumer = $this->requireRecord($consumerId);
        $consumerManifest = ModuleManifest::fromArray($consumer['manifest']);
        $constraint = $consumerManifest->optionalDependencies[$dependencyId] ?? null;
        if ($constraint === null) {
            throw new \LogicException(sprintf(
                'Module %s did not declare optional dependency %s.',
                $consumerId,
                $dependencyId
            ));
        }

        $dependency = $this->registry->get($dependencyId);
        if ($dependency === null || $dependency['state'] !== ModuleRegistry::STATE_ENABLED) {
            return false;
        }

        $dependencyManifest = ModuleManifest::fromArray($dependency['manifest']);
        return VersionConstraint::matches($dependencyManifest->version, $constraint);
    }

    /** @return list<string> */
    public function installedDependents(string $id): array
    {
        return $this->dependents($id, false);
    }

    /** @return list<string> */
    public function enabledDependents(string $id): array
    {
        return $this->dependents($id, true);
    }

    /** @return list<string> */
    public function requiredDependencies(string $id): array
    {
        $record = $this->requireRecord($id);
        $manifest = ModuleManifest::fromArray($record['manifest']);
        $ids = array_keys($manifest->dependencies);
        sort($ids);
        return $ids;
    }

    /** @return array{order:list<string>,errors:array<string,string>} */
    public function enabledBootPlan(): array
    {
        $records = $this->registry->all();
        $active = [];
        $errors = [];

        foreach ($records as $id => $record) {
            if ($record['state'] === ModuleRegistry::STATE_ENABLED) {
                $active[$id] = ModuleManifest::fromArray($record['manifest']);
            }
        }

        $activeIds = array_keys($active);
        for ($left = 0, $count = count($activeIds); $left < $count; $left++) {
            for ($right = $left + 1; $right < $count; $right++) {
                $leftId = $activeIds[$left];
                $rightId = $activeIds[$right];
                if (self::namespacesOverlap($active[$leftId]->autoloadNamespace, $active[$rightId]->autoloadNamespace)) {
                    $errors[$leftId] = 'Autoload namespace overlaps enabled module: ' . $rightId;
                    $errors[$rightId] = 'Autoload namespace overlaps enabled module: ' . $leftId;
                }
            }
        }

        foreach ($active as $id => $manifest) {
            if (isset($errors[$id])) {
                continue;
            }
            foreach ($manifest->dependencies as $dependencyId => $constraint) {
                $dependencyRecord = $records[$dependencyId] ?? null;
                if ($dependencyRecord === null || $dependencyRecord['state'] !== ModuleRegistry::STATE_ENABLED) {
                    $errors[$id] = 'Required dependency is not enabled: ' . $dependencyId;
                    break;
                }
                $dependencyManifest = ModuleManifest::fromArray($dependencyRecord['manifest']);
                if (!VersionConstraint::matches($dependencyManifest->version, $constraint)) {
                    $errors[$id] = sprintf('Required dependency %s version %s does not satisfy %s.', $dependencyId, $dependencyManifest->version, $constraint);
                    break;
                }
            }
        }

        do {
            $changed = false;
            foreach ($active as $id => $manifest) {
                if (isset($errors[$id])) {
                    continue;
                }
                foreach (array_keys($manifest->dependencies) as $dependencyId) {
                    if (isset($errors[$dependencyId])) {
                        $errors[$id] = 'Required dependency is not bootable: ' . $dependencyId;
                        $changed = true;
                        break;
                    }
                }
            }
        } while ($changed);

        $nodes = array_diff_key($active, $errors);
        $indegree = array_fill_keys(array_keys($nodes), 0);
        $edges = array_fill_keys(array_keys($nodes), []);

        foreach ($nodes as $id => $manifest) {
            foreach (array_keys($manifest->dependencies) as $dependencyId) {
                if (isset($nodes[$dependencyId])) {
                    self::addEdge($dependencyId, $id, $edges, $indegree);
                }
            }
        }

        $consumerIds = array_keys($nodes);
        sort($consumerIds);
        foreach ($consumerIds as $id) {
            $optionalIds = array_keys($nodes[$id]->optionalDependencies);
            sort($optionalIds);
            foreach ($optionalIds as $dependencyId) {
                if (!isset($nodes[$dependencyId])) {
                    continue;
                }
                $constraint = $nodes[$id]->optionalDependencies[$dependencyId];
                if (!VersionConstraint::matches($nodes[$dependencyId]->version, $constraint)) {
                    continue;
                }
                if (self::hasPath($id, $dependencyId, $edges)) {
                    continue;
                }
                self::addEdge($dependencyId, $id, $edges, $indegree);
            }
        }

        $queue = [];
        foreach ($indegree as $id => $degree) {
            if ($degree === 0) {
                $queue[] = $id;
            }
        }
        sort($queue);

        $order = [];
        while ($queue !== []) {
            $id = array_shift($queue);
            $order[] = $id;
            sort($edges[$id]);
            foreach ($edges[$id] as $dependent) {
                $indegree[$dependent]--;
                if ($indegree[$dependent] === 0) {
                    $queue[] = $dependent;
                    sort($queue);
                }
            }
        }

        if (count($order) !== count($nodes)) {
            foreach ($indegree as $id => $degree) {
                if ($degree > 0) {
                    $errors[$id] = 'Module dependency cycle detected.';
                }
            }
            $order = array_values(array_filter($order, static fn(string $id): bool => !isset($errors[$id])));
        }

        ksort($errors);
        return ['order' => $order, 'errors' => $errors];
    }

    /** @return list<string> */
    private function dependents(string $id, bool $enabledOnly): array
    {
        ModuleId::assertExternal($id);
        $dependents = [];
        foreach ($this->registry->all() as $otherId => $record) {
            if ($otherId === $id || ($enabledOnly && $record['state'] !== ModuleRegistry::STATE_ENABLED)) {
                continue;
            }
            $manifest = ModuleManifest::fromArray($record['manifest']);
            if (array_key_exists($id, $manifest->dependencies)) {
                $dependents[] = $otherId;
            }
        }
        sort($dependents);
        return $dependents;
    }

    private static function addEdge(string $from, string $to, array &$edges, array &$indegree): void
    {
        if (in_array($to, $edges[$from], true)) {
            return;
        }
        $edges[$from][] = $to;
        $indegree[$to]++;
    }

    private static function hasPath(string $from, string $to, array $edges): bool
    {
        $pending = [$from];
        $seen = [];
        while ($pending !== []) {
            $current = array_pop($pending);
            if ($current === $to) {
                return true;
            }
            if (isset($seen[$current])) {
                continue;
            }
            $seen[$current] = true;
            foreach ($edges[$current] ?? [] as $next) {
                $pending[] = $next;
            }
        }
        return false;
    }

    private static function namespacesOverlap(string $left, string $right): bool
    {
        $left = strtolower($left);
        $right = strtolower($right);
        return str_starts_with($left, $right) || str_starts_with($right, $left);
    }

    private function requireRecord(string $id): array
    {
        ModuleId::assertExternal($id);
        $record = $this->registry->get($id);
        if ($record === null) {
            throw new \LogicException('Unknown installed module: ' . $id);
        }
        return $record;
    }
}
