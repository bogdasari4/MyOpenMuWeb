<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Service;

use App\Alert;
use App\Core\Config\ConfigRepository;
use App\Core\Database\Database;
use App\Core\Repository\{AccountRepository, CharacterRepository};

final class CharacterService
{
    private const DISTRIBUTABLE_STATS = ['strength', 'agility', 'vitality', 'energy', 'leadership'];

    public function __construct(
        private readonly Database $database,
        private readonly CharacterRepository $characters,
        private readonly AccountRepository $accounts,
        private readonly OpenMuAdminApi $openMu,
        private readonly ConfigRepository $config
    ) {
    }

    public function reset(string $accountId, string $characterId, array $resetConfig, bool $execute = false): array
    {
        $attributeDefinition = $this->config->get('openmu.attribute_definition');
        if (!$execute) {
            $snapshot = $this->loadResetSnapshot($accountId, $characterId, $attributeDefinition, false);
            return $snapshot === [] ? [] : $this->buildResetResult($snapshot, $resetConfig);
        }

        $this->assertAccountOffline($accountId, '/account/reset');

        try {
            $this->database->transaction(function () use (
                $accountId,
                $characterId,
                $resetConfig,
                $attributeDefinition
            ): void {
                $snapshot = $this->loadResetSnapshot($accountId, $characterId, $attributeDefinition, true);
                if ($snapshot === []) {
                    throw new Alert(0x254, 'danger', '/account/reset');
                }

                $result = $this->buildResetResult($snapshot, $resetConfig);
                if (
                    $result['character']['stats']['level'] < $result['requirements']['level'] ||
                    $result['character']['zen'] < $result['requirements']['zen']
                ) {
                    throw new Alert(0x118, 'warning', '/account/reset');
                }

                $classId = (string) $snapshot['classid'];
                $resetBaseValues = $result['requirements']['resetstats'] ? $this->resetBaseValues($classId) : [];
                $spawn = $this->homeSpawn($classId);

                $newStats = $result['character']['stats'];
                $newStats['level'] = 1;
                $newStats['resets'] += 1;
                $newZen = $result['character']['zen'] - $result['requirements']['zen'];

                if ($this->characters->updateInventoryMoney((string) $snapshot['inventoryid'], (int) $newZen) !== 1) {
                    throw new \RuntimeException('Reset inventory update affected an unexpected number of rows.');
                }

                $statValues = [
                    $attributeDefinition['level'] => $newStats['level'],
                    $attributeDefinition['resets'] => $newStats['resets'],
                ];

                foreach ($resetBaseValues as $definitionId => $baseValue) {
                    $statValues[$definitionId] = $baseValue;
                }

                if ($statValues === [] || $this->characters->updateStatValues($characterId, $statValues) !== count($statValues)) {
                    throw new \RuntimeException('Reset stat update affected an unexpected number of rows.');
                }

                $levelUpPoints = null;
                if ($result['requirements']['addpoints']) {
                    if (!isset($result['requirements']['pointsforclass'][$classId]['point'])) {
                        throw new \RuntimeException('Reset points configuration is missing for the character class.');
                    }

                    $levelUpPoints = (int) $result['requirements']['pointsforclass'][$classId]['point'] * (int) $newStats['resets'];
                }

                if ($this->characters->updateResetState($accountId, $characterId, $levelUpPoints) !== 1) {
                    throw new \RuntimeException('Reset character update affected an unexpected number of rows.');
                }

                if ($this->characters->updatePosition(
                    $accountId,
                    $characterId,
                    (string) $spawn['map_id'],
                    (int) $spawn['x'],
                    (int) $spawn['y']
                ) !== 1) {
                    throw new \RuntimeException('Reset character relocation failed.');
                }
            });
        } catch (Alert $alert) {
            throw $alert;
        } catch (\Throwable $throwable) {
            throw new Alert(0x254, 'danger', '/account/reset', $throwable);
        }

        throw new Alert(0x240, 'success', '/account/reset');
    }

    public function addStats(string $accountId, string $characterId, array $addStatsConfig, mixed $data = null): array
    {
        $attributeDefinition = $this->config->get('openmu.attribute_definition');
        $definitions = $this->distributableDefinitions($attributeDefinition);

        if ($data === null) {
            $snapshot = $this->loadAddStatsSnapshot(
                $accountId,
                $characterId,
                $definitions,
                $attributeDefinition,
                false
            );

            if ($snapshot === []) {
                throw new Alert(0x22f, 'warning', '/account/addstats');
            }

            return $this->buildAddStatsResult($snapshot);
        }

        if (!is_array($data)) {
            throw new Alert(0x2f2, 'info', '/account/addstats');
        }

        $this->assertAccountOffline($accountId, '/account/addstats');

        try {
            $this->database->transaction(function () use (
                $accountId,
                $characterId,
                $addStatsConfig,
                $data,
                $definitions,
                $attributeDefinition
            ): void {
                $snapshot = $this->loadAddStatsSnapshot(
                    $accountId,
                    $characterId,
                    $definitions,
                    $attributeDefinition,
                    true
                );

                if ($snapshot === []) {
                    throw new Alert(0x22f, 'warning', '/account/addstats');
                }

                $increments = $this->normalizeAddStatsInput($data, $snapshot['allowedstats'], $addStatsConfig);
                if ($increments === []) {
                    throw new Alert(0x217, 'info', '/account/addstats');
                }

                $usedPoints = array_sum($increments);
                if ($usedPoints > $snapshot['leveluppoints']) {
                    throw new Alert(0x3a8, 'info', '/account/addstats');
                }

                $statValues = [];
                foreach ($increments as $key => $increment) {
                    $newValue = $snapshot['stats'][$key] + $increment;
                    if ($newValue > $this->getAddStatsMax($addStatsConfig, $key)) {
                        throw new Alert(0x3d7, 'info', '/account/addstats');
                    }

                    $statValues[$attributeDefinition[$key]] = $newValue;
                }

                if ($this->characters->updateStatValues($characterId, $statValues) !== count($statValues)) {
                    throw new \RuntimeException('AddStats stat update affected an unexpected number of rows.');
                }

                if ($this->characters->updateLevelUpPoints(
                    $accountId,
                    $characterId,
                    $snapshot['leveluppoints'] - $usedPoints
                ) !== 1) {
                    throw new \RuntimeException('AddStats character update affected an unexpected number of rows.');
                }
            });
        } catch (Alert $alert) {
            throw $alert;
        } catch (\Throwable $throwable) {
            throw new Alert(0x2f2, 'danger', '/account/addstats', $throwable);
        }

        throw new Alert(0x1ef, 'success', '/account/addstats');
    }

    public function teleport(string $accountId, string $characterId, int $warpIndex): void
    {
        if (!in_array($warpIndex, $this->teleportWarpIndexes(), true)) {
            throw new Alert(0x2f2, 'warning', '/account/teleport');
        }

        $this->assertAccountOffline($accountId, '/account/teleport');

        try {
            $this->database->transaction(function () use ($accountId, $characterId, $warpIndex): void {
                $character = $this->characters->currentMap($accountId, $characterId, true);
                if ($character === false) {
                    throw new Alert(0x22f, 'warning', '/account/teleport');
                }

                $destination = $this->characters->teleportDestination($accountId, $characterId, $warpIndex);
                if ($destination === false) {
                    throw new Alert(0x2f2, 'warning', '/account/teleport');
                }

                $mapId = (string) $destination['map_id'];
                if ((string) $character['current_map_id'] === $mapId) {
                    throw new Alert(0x39d, 'info', '/account/teleport');
                }

                [$x, $y] = $this->randomGatePosition($destination);
                if ($this->characters->updatePosition($accountId, $characterId, $mapId, $x, $y) !== 1) {
                    throw new \RuntimeException('Teleport character update affected an unexpected number of rows.');
                }
            });
        } catch (Alert $alert) {
            throw $alert;
        } catch (\Throwable $throwable) {
            throw new Alert(0x3de, 'danger', '/account/teleport', $throwable);
        }

        throw new Alert(0x21c, 'success', '/account/teleport');
    }

    public function publicTeleportDestinations(string $accountId, string $characterId): array
    {
        $configured = $this->teleportWarpIndexes();
        if ($configured === []) {
            return [];
        }

        $byIndex = [];
        foreach ($this->characters->teleportDestinations($accountId, $characterId, $configured) as $destination) {
            $index = (int) $destination['warp_index'];
            if (isset($byIndex[$index])) {
                throw new \RuntimeException('Duplicate OpenMU WarpInfo index for the character game configuration.');
            }
            $byIndex[$index] = [
                'id' => $index,
                'name' => (string) $destination['map_name'],
            ];
        }

        $result = [];
        foreach ($configured as $index) {
            if (isset($byIndex[$index])) {
                $result[] = $byIndex[$index];
            }
        }

        return $result;
    }


    public function adminTeleportOptions(array $configured): array
    {
        $configuredOrder = [];
        $configuredSet = [];
        foreach ($configured as $value) {
            if ((is_int($value) || (is_string($value) && ctype_digit($value))) && (int) $value >= 0) {
                $index = (int) $value;
                if (!isset($configuredSet[$index])) {
                    $configuredOrder[] = $index;
                    $configuredSet[$index] = true;
                }
            }
        }

        try {
            $rows = $this->characters->adminTeleportDestinations();
            $available = true;
        } catch (\Throwable) {
            $rows = [];
            $available = false;
        }

        $options = [];
        foreach ($rows as $row) {
            $index = isset($row['warp_index']) ? (int) $row['warp_index'] : -1;
            $mapName = trim((string) ($row['map_name'] ?? ''));
            if ($index < 0 || $mapName === '') {
                continue;
            }

            if (!isset($options[$index])) {
                $options[$index] = [
                    'id' => $index,
                    'maps' => [],
                    'known' => true,
                    'selected' => isset($configuredSet[$index]),
                ];
            }
            $options[$index]['maps'][$mapName] = true;
        }

        foreach ($configuredOrder as $index) {
            if (!isset($options[$index])) {
                $options[$index] = [
                    'id' => $index,
                    'maps' => [],
                    'known' => false,
                    'selected' => true,
                ];
            }
        }

        $remaining = array_values(array_diff(array_keys($options), $configuredOrder));
        sort($remaining, SORT_NUMERIC);
        $orderedIndexes = array_merge($configuredOrder, $remaining);

        $result = [];
        foreach ($orderedIndexes as $index) {
            $option = $options[$index];
            $maps = array_keys($option['maps']);
            sort($maps, SORT_NATURAL | SORT_FLAG_CASE);
            $result[] = [
                'id' => $option['id'],
                'maps' => $maps,
                'known' => $option['known'],
                'selected' => $option['selected'],
                'ambiguous' => count($maps) > 1,
            ];
        }

        return [
            'available' => $available,
            'options' => $result,
        ];
    }

    public function resetClassLabels(array $classIds): array
    {
        $labels = [];
        foreach ($classIds as $classId) {
            if (is_string($classId) && $classId !== '') {
                $labels[$classId] = $classId;
            }
        }
        if ($labels === []) {
            return [];
        }

        try {
            foreach ($this->characters->characterClassNames(array_keys($labels)) as $row) {
                $id = (string) ($row['id'] ?? '');
                $name = trim((string) ($row['name'] ?? ''));
                if (isset($labels[$id]) && $name !== '') {
                    $labels[$id] = $name;
                }
            }
        } catch (\Throwable) {
            // Settings must remain reachable when OpenMU data is temporarily unavailable.
        }

        return $labels;
    }

    public function fullCharacterInfo(string $name): array
    {
        $rows = $this->characters->profileRows($name);
        if ($rows === []) {
            return [];
        }

        $definitions = $this->config->get('openmu.attribute_definition');
        $first = $rows[0];

        $result = [
            'name' => $first['name'],
            'class' => [
                'id' => (int) $first['class_number'],
                'name' => (string) $first['class_name'],
            ],
            'stats' => [],
            'location' => [
                'map' => (string) $first['map_name'],
                'x' => $first['position_x'],
                'y' => $first['position_y'],
            ],
            'guild' => [],
        ];

        $definitionToKey = array_flip($definitions);
        foreach ($rows as $row) {
            if (isset($definitionToKey[$row['definition_id']])) {
                $result['stats'][$definitionToKey[$row['definition_id']]] = $row['value'];
            }
        }

        $guild = $this->characters->guildForCharacter((string) $first['id']);
        if ($guild !== false) {
            $result['guild'] = [
                'name' => $guild['name'],
                'logo' => (string) $guild['logo'],
            ];
        }

        return $result;
    }

    private function loadResetSnapshot(
        string $accountId,
        string $characterId,
        array $attributeDefinition,
        bool $forUpdate
    ): array {
        $rows = $this->characters->resetSnapshot($accountId, $characterId, $forUpdate);

        if ($rows === []) {
            return [];
        }

        $definitionToKey = array_flip($attributeDefinition);
        $stats = [];
        foreach ($rows as $row) {
            $definitionId = (string) $row['definition_id'];
            if (isset($definitionToKey[$definitionId])) {
                $stats[$definitionToKey[$definitionId]] = $row['value'];
            }
        }

        if (!isset($stats['level'], $stats['resets'])) {
            return [];
        }

        return [
            'classid' => $rows[0]['class_id'],
            'zen' => $rows[0]['money'],
            'inventoryid' => $rows[0]['inventory_id'],
            'leveluppoints' => $rows[0]['level_up_points'],
            'stats' => $stats,
        ];
    }

    private function buildResetResult(array $snapshot, array $config): array
    {
        $result = [
            'character' => [
                'stats' => $snapshot['stats'],
                'zen' => $snapshot['zen'],
            ],
        ];

        $requirements = null;
        foreach ($config['requirements'] as $candidate) {
            if (
                $result['character']['stats']['resets'] >= $candidate['resetmin'] &&
                $result['character']['stats']['resets'] <= $candidate['resetmax']
            ) {
                $requirements = $candidate;
                break;
            }
        }

        if ($requirements === null) {
            throw new Alert(0x389, 'danger', '/account');
        }

        $requirements['zen'] *= $result['character']['stats']['resets'] + 1;
        $result['requirements'] = $requirements;

        return $result;
    }

    private function loadAddStatsSnapshot(
        string $accountId,
        string $characterId,
        array $definitions,
        array $attributeDefinition,
        bool $forUpdate
    ): array {
        $rows = $this->characters->addStatsSnapshot(
            $accountId,
            $characterId,
            array_values($definitions),
            $forUpdate
        );

        if ($rows === []) {
            return [];
        }

        $definitionToKey = array_flip($definitions);
        $stats = [];
        foreach ($rows as $row) {
            if (isset($definitionToKey[$row['definition_id']])) {
                $stats[$definitionToKey[$row['definition_id']]] = (int) $row['value'];
            }
        }

        $allowedStats = array_values(array_intersect(self::DISTRIBUTABLE_STATS, array_keys($stats)));
        if ($allowedStats === []) {
            return [];
        }

        return [
            'leveluppoints' => (int) $rows[0]['level_up_points'],
            'allowedstats' => $allowedStats,
            'stats' => $stats,
        ];
    }

    private function normalizeAddStatsInput(array $data, array $allowedStats, array $config): array
    {
        $increments = [];

        foreach ($data as $key => $rawValue) {
            if (!is_string($key) || !in_array($key, $allowedStats, true)) {
                throw new Alert(0x2f2, 'info', '/account/addstats');
            }

            if (!is_int($rawValue) && !is_string($rawValue)) {
                throw new Alert(0x2f2, 'info', '/account/addstats');
            }

            $value = filter_var(
                $rawValue,
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 0, 'max_range' => $this->getAddStatsMax($config, $key)]]
            );

            if ($value === false) {
                throw new Alert(0x2f2, 'info', '/account/addstats');
            }

            if ($value !== 0) {
                $increments[$key] = $value;
            }
        }

        return $increments;
    }

    private function getAddStatsMax(array $config, string $key): int
    {
        if (!isset($config['max'][$key]) || !is_int($config['max'][$key]) || $config['max'][$key] < 0) {
            throw new \RuntimeException('AddStats max configuration is invalid for stat: ' . $key);
        }

        return $config['max'][$key];
    }

    private function buildAddStatsResult(array $snapshot): array
    {
        return [
            'character' => [
                'point' => $snapshot['leveluppoints'],
                'stats' => $snapshot['stats'],
            ],
        ];
    }

    private function assertAccountOffline(string $accountId, string $redirect): void
    {
        $loginName = $this->accounts->loginName($accountId);
        if ($loginName === null) {
            throw new Alert(0x503, 'danger', $redirect);
        }

        $online = $this->openMu->accountOnline($loginName);
        if ($online === true) {
            throw new Alert(0x409, 'warning', $redirect);
        }

        if ($online === null) {
            throw new Alert(0x503, 'danger', $redirect);
        }
    }

    private function distributableDefinitions(array $attributeDefinition): array
    {
        $definitions = [];
        foreach (self::DISTRIBUTABLE_STATS as $key) {
            if (isset($attributeDefinition[$key])) {
                $definitions[$key] = $attributeDefinition[$key];
            }
        }

        if ($definitions === []) {
            throw new \RuntimeException('No distributable stat definitions are configured.');
        }

        return $definitions;
    }

    private function resetBaseValues(string $classId): array
    {
        $values = [];
        foreach ($this->characters->resetBaseStats($classId) as $row) {
            $definitionId = (string) ($row['definition_id'] ?? '');
            if ($definitionId === '' || $row['base_value'] === null || isset($values[$definitionId])) {
                throw new \RuntimeException('OpenMU reset stat definitions are invalid or duplicated.');
            }
            $values[$definitionId] = (float) $row['base_value'];
        }

        if ($values === []) {
            throw new \RuntimeException('OpenMU reset stat definitions are missing.');
        }

        return $values;
    }

    private function homeSpawn(string $classId): array
    {
        $gates = $this->characters->homeSpawnGates($classId);
        if (count($gates) !== 1) {
            throw new \RuntimeException('OpenMU class home map must expose exactly one database spawn gate for website reset.');
        }

        [$x, $y] = $this->randomGatePosition($gates[0]);
        return ['map_id' => (string) $gates[0]['map_id'], 'x' => $x, 'y' => $y];
    }

    private function randomGatePosition(array $gate): array
    {
        foreach (['x1', 'y1', 'x2', 'y2'] as $key) {
            if (!isset($gate[$key]) || !is_numeric($gate[$key])) {
                throw new \RuntimeException('OpenMU gate coordinates are invalid.');
            }
        }

        $x1 = (int) $gate['x1'];
        $x2 = (int) $gate['x2'];
        $y1 = (int) $gate['y1'];
        $y2 = (int) $gate['y2'];
        if ($x1 < 0 || $x2 > 255 || $y1 < 0 || $y2 > 255 || $x1 > $x2 || $y1 > $y2) {
            throw new \RuntimeException('OpenMU gate rectangle is invalid.');
        }

        return [random_int($x1, $x2), random_int($y1, $y2)];
    }

    private function teleportWarpIndexes(): array
    {
        $warps = $this->config->get('account')['teleport']['warps'] ?? [];
        if (!is_array($warps)) {
            return [];
        }

        $result = [];
        foreach ($warps as $warp) {
            if (!is_int($warp) || $warp < 0 || in_array($warp, $result, true)) {
                throw new \RuntimeException('Public teleport WarpInfo allow-list is invalid.');
            }
            $result[] = $warp;
        }

        return $result;
    }

}
