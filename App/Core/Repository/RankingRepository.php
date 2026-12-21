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

final class RankingRepository
{
    public function __construct(private readonly Database $database)
    {
    }

    public function characters(string $resetDefinition, string $levelDefinition, int $limit): array
    {
        return $this->database->fetchAll(
            'SELECT c."Name" AS name, cc."Number" AS class_number, cc."Name" AS class_name,
                    COALESCE(resets_attr."Value", 0) AS resets, COALESCE(levels_attr."Value", 0) AS level
             FROM data."Character" c
             INNER JOIN config."CharacterClass" cc ON cc."Id" = c."CharacterClassId"
             LEFT OUTER JOIN data."StatAttribute" resets_attr ON c."Id" = resets_attr."CharacterId" AND resets_attr."DefinitionId" = :reset_definition
             LEFT OUTER JOIN data."StatAttribute" levels_attr ON c."Id" = levels_attr."CharacterId" AND levels_attr."DefinitionId" = :level_definition
             ORDER BY resets DESC, level DESC
             LIMIT :limit',
            [
                'reset_definition' => $resetDefinition,
                'level_definition' => $levelDefinition,
                'limit' => $limit,
            ]
        );
    }

    public function guilds(int $limit): array
    {
        return $this->database->fetchAll(
            'SELECT guilds."Id" AS id, guilds."Name" AS name, guilds."Logo"::TEXT AS logo,
                    guilds."Score" AS score, COUNT(members."Id") AS member_count
             FROM guild."Guild" guilds
             INNER JOIN guild."GuildMember" members ON members."GuildId" = guilds."Id"
             GROUP BY guilds."Id"
             ORDER BY guilds."Score" DESC
             LIMIT :limit',
            ['limit' => $limit]
        );
    }
}
