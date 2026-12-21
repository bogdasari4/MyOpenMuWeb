<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Repository;

use App\Core\Database\Database;

final class CharacterRepository
{
    public function __construct(private readonly Database $database)
    {
    }

    public function currentMap(string $accountId, string $characterId, bool $forUpdate = false): array|false
    {
        $sql = 'SELECT "CurrentMapId" AS current_map_id FROM data."Character" WHERE "Id" = :character_id AND "AccountId" = :account_id';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }

        return $this->database->fetchOne($sql, ['character_id' => $characterId, 'account_id' => $accountId]);
    }

    public function updatePosition(string $accountId, string $characterId, string $mapId, int $x, int $y): int
    {
        return $this->database->execute(
            'UPDATE data."Character" SET "CurrentMapId" = :map_id, "PositionX" = :position_x, "PositionY" = :position_y
             WHERE "Id" = :character_id AND "AccountId" = :account_id',
            [
                'map_id' => $mapId,
                'position_x' => $x,
                'position_y' => $y,
                'character_id' => $characterId,
                'account_id' => $accountId,
            ]
        );
    }

    public function resetSnapshot(string $accountId, string $characterId, bool $forUpdate): array
    {
        $sql = 'SELECT c."CharacterClassId" AS class_id, i."Money" AS money, i."Id" AS inventory_id,
                       c."LevelUpPoints" AS level_up_points, sa."DefinitionId" AS definition_id, sa."Value" AS value
                FROM data."Character" c
                INNER JOIN data."ItemStorage" i ON i."Id" = c."InventoryId"
                INNER JOIN data."StatAttribute" sa ON sa."CharacterId" = c."Id"
                WHERE c."Id" = :character_id AND c."AccountId" = :account_id';

        if ($forUpdate) {
            $sql .= ' FOR UPDATE OF c, i, sa';
        }

        return $this->database->fetchAll($sql, ['character_id' => $characterId, 'account_id' => $accountId]);
    }

    public function resetBaseStats(string $classId): array
    {
        return $this->database->fetchAll(
            'SELECT "AttributeId" AS definition_id, "BaseValue" AS base_value
             FROM config."StatAttributeDefinition"
             WHERE "CharacterClassId" = :class_id AND "IncreasableByPlayer" = TRUE
             ORDER BY "AttributeId", "Id"',
            ['class_id' => $classId]
        );
    }

    public function homeSpawnGates(string $classId): array
    {
        return $this->database->fetchAll(
            'SELECT cc."HomeMapId" AS map_id, eg."X1" AS x1, eg."Y1" AS y1, eg."X2" AS x2, eg."Y2" AS y2
             FROM config."CharacterClass" cc
             INNER JOIN config."ExitGate" eg ON eg."MapId" = cc."HomeMapId"
             WHERE cc."Id" = :class_id AND eg."IsSpawnGate" = TRUE
             ORDER BY eg."Id"',
            ['class_id' => $classId]
        );
    }

    public function addStatsSnapshot(string $accountId, string $characterId, array $definitions, bool $forUpdate): array
    {
        [$definitionSql, $params] = $this->definitionList($definitions, 'definition_');
        $params['character_id'] = $characterId;
        $params['account_id'] = $accountId;

        $sql = 'SELECT c."CharacterClassId" AS class_id, c."LevelUpPoints" AS level_up_points,
                       sa."DefinitionId" AS definition_id, sa."Value" AS value
                FROM data."Character" c
                INNER JOIN data."StatAttribute" sa ON sa."CharacterId" = c."Id"
                WHERE c."Id" = :character_id AND c."AccountId" = :account_id
                  AND sa."DefinitionId" IN (' . $definitionSql . ')
                  AND EXISTS (
                      SELECT 1
                      FROM config."StatAttributeDefinition" sad
                      WHERE sad."CharacterClassId" = c."CharacterClassId"
                        AND sad."AttributeId" = sa."DefinitionId"
                        AND sad."IncreasableByPlayer" = TRUE
                  )';

        if ($forUpdate) {
            $sql .= ' FOR UPDATE OF c, sa';
        }

        return $this->database->fetchAll($sql, $params);
    }

    public function teleportDestination(string $accountId, string $characterId, int $warpIndex): array|false
    {
        return $this->database->fetchOne(
            'SELECT wi."Index" AS warp_index, gm."Id" AS map_id, gm."Name" AS map_name,
                    eg."X1" AS x1, eg."Y1" AS y1, eg."X2" AS x2, eg."Y2" AS y2
             FROM data."Character" c
             INNER JOIN config."CharacterClass" cc ON cc."Id" = c."CharacterClassId"
             INNER JOIN config."WarpInfo" wi
               ON wi."GameConfigurationId" = cc."GameConfigurationId" AND wi."Index" = :warp_index
             INNER JOIN config."ExitGate" eg ON eg."Id" = wi."GateId"
             INNER JOIN config."GameMapDefinition" gm ON gm."Id" = eg."MapId"
             WHERE c."Id" = :character_id AND c."AccountId" = :account_id',
            ['warp_index' => $warpIndex, 'character_id' => $characterId, 'account_id' => $accountId]
        );
    }

    public function teleportDestinations(string $accountId, string $characterId, array $warpIndexes): array
    {
        [$warpSql, $params] = $this->integerList($warpIndexes, 'warp_');
        $params['character_id'] = $characterId;
        $params['account_id'] = $accountId;

        return $this->database->fetchAll(
            'SELECT wi."Index" AS warp_index, gm."Id" AS map_id, gm."Name" AS map_name,
                    eg."X1" AS x1, eg."Y1" AS y1, eg."X2" AS x2, eg."Y2" AS y2
             FROM data."Character" c
             INNER JOIN config."CharacterClass" cc ON cc."Id" = c."CharacterClassId"
             INNER JOIN config."WarpInfo" wi
               ON wi."GameConfigurationId" = cc."GameConfigurationId" AND wi."Index" IN (' . $warpSql . ')
             INNER JOIN config."ExitGate" eg ON eg."Id" = wi."GateId"
             INNER JOIN config."GameMapDefinition" gm ON gm."Id" = eg."MapId"
             WHERE c."Id" = :character_id AND c."AccountId" = :account_id',
            $params
        );
    }

    public function adminTeleportDestinations(): array
    {
        return $this->database->fetchAll(
            'SELECT DISTINCT wi."Index" AS warp_index, gm."Name" AS map_name
             FROM config."GameServerDefinition" gsd
             INNER JOIN config."WarpInfo" wi ON wi."GameConfigurationId" = gsd."GameConfigurationId"
             INNER JOIN config."ExitGate" eg ON eg."Id" = wi."GateId"
             INNER JOIN config."GameMapDefinition" gm ON gm."Id" = eg."MapId"
             ORDER BY wi."Index", gm."Name"'
        );
    }

    public function updateInventoryMoney(string $inventoryId, int $money): int
    {
        return $this->database->execute(
            'UPDATE data."ItemStorage" SET "Money" = :money WHERE "Id" = :inventory_id',
            ['money' => $money, 'inventory_id' => $inventoryId]
        );
    }

    public function updateStatValues(string $characterId, array $valuesByDefinition): int
    {
        if ($valuesByDefinition === []) {
            throw new \InvalidArgumentException('At least one stat value is required.');
        }

        $cases = [];
        $definitions = [];
        $params = ['character_id' => $characterId];
        $index = 0;

        foreach ($valuesByDefinition as $definitionId => $value) {
            $definitionKey = 'definition_' . $index;
            $valueKey = 'value_' . $index;
            $cases[] = 'WHEN "DefinitionId" = :' . $definitionKey . ' THEN :' . $valueKey;
            $definitions[] = ':' . $definitionKey;
            $params[$definitionKey] = $definitionId;
            $params[$valueKey] = $value;
            ++$index;
        }

        return $this->database->execute(
            'UPDATE data."StatAttribute" SET "Value" = CASE ' . implode(' ', $cases) .
            ' ELSE "Value" END WHERE "CharacterId" = :character_id AND "DefinitionId" IN (' . implode(', ', $definitions) . ')',
            $params
        );
    }

    public function updateResetState(string $accountId, string $characterId, ?int $levelUpPoints): int
    {
        $sql = 'UPDATE data."Character" SET "Experience" = :experience';
        $params = [
            'experience' => 0,
            'character_id' => $characterId,
            'account_id' => $accountId,
        ];

        if ($levelUpPoints !== null) {
            $sql .= ', "LevelUpPoints" = :level_up_points';
            $params['level_up_points'] = $levelUpPoints;
        }

        $sql .= ' WHERE "Id" = :character_id AND "AccountId" = :account_id';

        return $this->database->execute($sql, $params);
    }

    public function updateLevelUpPoints(string $accountId, string $characterId, int $points): int
    {
        return $this->database->execute(
            'UPDATE data."Character" SET "LevelUpPoints" = :level_up_points WHERE "Id" = :character_id AND "AccountId" = :account_id',
            ['level_up_points' => $points, 'character_id' => $characterId, 'account_id' => $accountId]
        );
    }


    public function characterClassNames(array $classIds): array
    {
        if ($classIds === []) {
            return [];
        }

        $placeholders = [];
        $params = [];
        foreach (array_values($classIds) as $index => $classId) {
            if (!is_string($classId) || $classId === '') {
                throw new \InvalidArgumentException('Character class IDs must be non-empty strings.');
            }
            $key = 'class_' . $index;
            $placeholders[] = ':' . $key;
            $params[$key] = $classId;
        }

        return $this->database->fetchAll(
            'SELECT "Id" AS id, "Name" AS name FROM config."CharacterClass" WHERE "Id" IN (' . implode(', ', $placeholders) . ') ORDER BY "Number", "Id"',
            $params
        );
    }

    public function profileRows(string $name): array
    {
        return $this->database->fetchAll(
            'SELECT c."Id" AS id, c."Name" AS name, cc."Number" AS class_number, cc."Name" AS class_name,
                    gm."Name" AS map_name, c."PositionX" AS position_x, c."PositionY" AS position_y,
                    sa."DefinitionId" AS definition_id, sa."Value" AS value
             FROM data."Character" c
             INNER JOIN config."CharacterClass" cc ON cc."Id" = c."CharacterClassId"
             INNER JOIN config."GameMapDefinition" gm ON gm."Id" = c."CurrentMapId"
             INNER JOIN data."StatAttribute" sa ON sa."CharacterId" = c."Id"
             WHERE c."Name" = :name',
            ['name' => $name]
        );
    }


    public function guildForCharacter(string $characterId): array|false
    {
        return $this->database->fetchOne(
            'SELECT guild."Name" AS name, guild."Logo"::TEXT AS logo
             FROM guild."GuildMember" guildmember, guild."Guild" guild
             WHERE guildmember."Id" = :id AND guild."Id" = guildmember."GuildId"',
            ['id' => $characterId]
        );
    }

    private function integerList(array $values, string $prefix): array
    {
        if ($values === []) {
            throw new \InvalidArgumentException('At least one integer value is required.');
        }

        $placeholders = [];
        $params = [];
        foreach (array_values($values) as $index => $value) {
            if (!is_int($value)) {
                throw new \InvalidArgumentException('Integer list values must be integers.');
            }
            $key = $prefix . $index;
            $placeholders[] = ':' . $key;
            $params[$key] = $value;
        }

        return [implode(', ', $placeholders), $params];
    }

    private function definitionList(array $definitions, string $prefix): array
    {
        if ($definitions === []) {
            throw new \InvalidArgumentException('At least one attribute definition is required.');
        }

        $placeholders = [];
        $params = [];
        $index = 0;
        foreach ($definitions as $definitionId) {
            $key = $prefix . $index++;
            $placeholders[] = ':' . $key;
            $params[$key] = $definitionId;
        }

        return [implode(', ', $placeholders), $params];
    }
}
