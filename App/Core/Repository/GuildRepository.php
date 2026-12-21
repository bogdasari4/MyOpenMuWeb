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

final class GuildRepository
{
    public function __construct(private readonly Database $database)
    {
    }

    public function byName(string $name, string $levelDefinition, string $resetDefinition): array
    {
        return $this->database->fetchAll(
            'SELECT g."Id" AS guild_id, g."AllianceGuildId" AS alliance_guild_id, g."Name" AS guild_name,
                    g."Logo"::TEXT AS logo_text, g."Score" AS score, c."Name" AS character_name,
                    cc."Number" AS class_number, cc."Name" AS class_name, COALESCE(levels."Value", 0) AS level,
                    COALESCE(resets."Value", 0) AS resets, gm."Status" AS status
             FROM guild."Guild" g
             INNER JOIN guild."GuildMember" gm ON g."Id" = gm."GuildId"
             INNER JOIN data."Character" c ON c."Id" = gm."Id"
             INNER JOIN config."CharacterClass" cc ON cc."Id" = c."CharacterClassId"
             LEFT OUTER JOIN data."StatAttribute" levels ON c."Id" = levels."CharacterId" AND levels."DefinitionId" = :level_definition
             LEFT OUTER JOIN data."StatAttribute" resets ON c."Id" = resets."CharacterId" AND resets."DefinitionId" = :reset_definition
             WHERE g."Name" = :name
             ORDER BY gm."Status" DESC',
            [
                'level_definition' => $levelDefinition,
                'reset_definition' => $resetDefinition,
                'name' => $name,
            ]
        );
    }
}
