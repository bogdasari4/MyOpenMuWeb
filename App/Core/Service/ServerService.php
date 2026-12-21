<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Service;

use App\Core\Config\ConfigRepository;
use App\Core\Repository\ServerRepository;

final class ServerService
{
    public function __construct(
        private readonly ServerRepository $servers,
        private readonly ConfigRepository $config
    ) {
    }

    public function serverConfigurationInfo(string $configurationId): array
    {
        $row = $this->servers->configuration($configurationId);
        if ($row === false) {
            return [];
        }

        return [
            'maxlevel' => $row['max_level'],
            'maxmasterlevel' => $row['max_master_level'],
            'experience' => $row['experience_rate'],
            'minmoblevelformasterexp' => $row['min_monster_level_for_master_exp'],
            'maxinvzen' => $row['max_inventory_money'],
            'maxvaultzen' => $row['max_vault_money'],
            'maxcharacc' => $row['max_characters_per_account'],
            'maxpartysize' => $row['max_party_size'],
            'itemdur' => $row['item_drop_duration'],
        ];
    }

    public function sideServerInfo(): array
    {
        $runtime = $this->config->get('runtime');
        $probe = is_array($runtime['openmu']['gameServerProbe'] ?? null) ? $runtime['openmu']['gameServerProbe'] : [];
        $result = [];

        foreach ($this->servers->servers() as $server) {
            $serverId = $server['server_id'];
            if (!isset($result[$serverId])) {
                $result[$serverId] = [
                    'status' => false,
                    'serverid' => $serverId,
                    'name' => $server['description'],
                    'experience' => $server['experience_rate'],
                    'configuration' => $server['configuration_id'],
                ];
            }

            if (!$result[$serverId]['status']) {
                $result[$serverId]['status'] = $this->probeGameServer($probe, (int) $server['network_port']);
            }
        }

        return $result;
    }

    private function probeGameServer(array $probe, int $port): bool
    {
        $host = trim((string) ($probe['host'] ?? ''));
        $timeout = (int) ($probe['timeout'] ?? 0);
        if ($host === '' || $port < 1 || $port > 65535 || $timeout < 1 || $timeout > 30) {
            return false;
        }

        $fp = @fsockopen($host, $port, $errno, $errstr, $timeout);
        if ($fp === false) {
            return false;
        }

        fclose($fp);
        return true;
    }
}
