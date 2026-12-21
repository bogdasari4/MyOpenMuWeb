<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Pages;

use App\Core\Adapter\PageAdapter;
use App\Core\Cache\CoreCacheProfiles;

final class About extends PageAdapter
{
    public function getInfo(): array
    {
        $cache = $this->cache();
        $serverCache = $this->app->cache->create(
            CoreCacheProfiles::block('serverInfo', $this->app->config->get('cache'))
        );

        return [
            'text' => $this->text('body.page.about', []),
            'info' => $cache->get(function (array $_config) use ($serverCache): array {
                $serverInfo = $serverCache->get(
                    fn(array $_serverConfig): array => $this->app->server->sideServerInfo()
                );

                $configurations = [];
                $result = [];
                foreach ($serverInfo as $server) {
                    $configurationId = (string) $server['configuration'];
                    $configurations[$configurationId] ??= $this->app->server->serverConfigurationInfo($configurationId);

                    $serverId = (string) $server['serverid'];
                    $result[$serverId] = $server;
                    $result[$serverId]['configuration'] = $configurations[$configurationId];
                }

                return $result;
            }),
        ];
    }
}
