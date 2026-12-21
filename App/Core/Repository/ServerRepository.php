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

final class ServerRepository
{
    public function __construct(private readonly Database $database)
    {
    }

    public function configuration(string $configurationId): array|false
    {
        return $this->database->fetchOne(
            'SELECT "MaximumLevel" AS max_level, "MaximumMasterLevel" AS max_master_level,
                    "ExperienceRate" AS experience_rate, "MinimumMonsterLevelForMasterExperience" AS min_monster_level_for_master_exp,
                    "MaximumInventoryMoney" AS max_inventory_money, "MaximumVaultMoney" AS max_vault_money,
                    "MaximumCharactersPerAccount" AS max_characters_per_account, "MaximumPartySize" AS max_party_size,
                    "ItemDropDuration" AS item_drop_duration
             FROM config."GameConfiguration" WHERE "Id" = :id',
            ['id' => $configurationId]
        );
    }

    public function servers(): array
    {
        return $this->database->fetchAll(
            'SELECT gameserverdefinition."ServerID" AS server_id, gameserverendpoint."NetworkPort" AS network_port,
                    gameserverdefinition."Description" AS description, gameserverdefinition."ExperienceRate" AS experience_rate,
                    gameserverdefinition."GameConfigurationId" AS configuration_id
             FROM config."GameServerDefinition" gameserverdefinition
             INNER JOIN config."GameServerEndpoint" gameserverendpoint ON gameserverendpoint."GameServerDefinitionId" = gameserverdefinition."Id"
             GROUP BY gameserverdefinition."ServerID", gameserverendpoint."NetworkPort", gameserverdefinition."Description",
                      gameserverdefinition."ExperienceRate", gameserverdefinition."GameConfigurationId"'
        );
    }
}
