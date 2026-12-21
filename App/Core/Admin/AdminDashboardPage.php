<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Admin;

use App\Core\Install\InstallationException;
use App\Core\Module\ModuleRegistry;
use App\Core\Module\ModuleRuntime;

final class AdminDashboardPage extends AdminPage
{
    public function getInfo(): array
    {
        $this->requireAdmin();
        $runtime = $this->app->installation->runtime();
        $system = $this->app->config->get('system');
        $modules = $this->app->moduleRegistry->all();
        $text = $this->app->translator->get('admin.dashboard', []);
        $text = is_array($text) ? $text : [];

        $database = [
            'ok' => false,
            'target' => sprintf(
                '%s:%d / %s',
                (string) $runtime['database']['host'],
                (int) $runtime['database']['port'],
                (string) $runtime['database']['dbname']
            ),
            'error' => null,
            'detail' => null,
        ];
        try {
            $this->app->installation->testDatabase($runtime['database']);
            $database['ok'] = true;
        } catch (InstallationException $exception) {
            $database['error'] = $this->installationError($exception);
        } catch (\Throwable $throwable) {
            $database['error'] = $this->translated('admin.dashboard.databaseCheckFailed');
            $database['detail'] = $throwable->getMessage();
        }

        $api = [
            'ok' => false,
            'target' => (string) $runtime['openmu']['adminApi']['baseUrl'],
            'error' => null,
            'detail' => null,
        ];
        try {
            $this->app->installation->testServerApi([
                'baseUrl' => $runtime['openmu']['adminApi']['baseUrl'],
                'apiKey' => $runtime['openmu']['adminApi']['apiKey'],
                'gameServerHost' => $runtime['openmu']['gameServerProbe']['host'],
            ]);
            $api['ok'] = true;
        } catch (InstallationException $exception) {
            $api['error'] = $this->installationError($exception);
        } catch (\Throwable $throwable) {
            $api['error'] = $this->translated('admin.dashboard.apiCheckFailed');
            $api['detail'] = $throwable->getMessage();
        }

        $servers = [];
        $serversError = null;
        $serversErrorDetail = null;
        if ($database['ok']) {
            try {
                foreach ($this->app->server->sideServerInfo() as $server) {
                    $servers[] = [
                        'id' => (string) $server['serverid'],
                        'name' => (string) $server['name'],
                        'online' => (bool) $server['status'],
                    ];
                }
            } catch (\Throwable $throwable) {
                $serversError = $this->translated('admin.dashboard.serverLoadFailed');
                $serversErrorDetail = $throwable->getMessage();
            }
        }

        $moduleStates = array_count_values(array_column($modules, 'state'));
        $problems = ($moduleStates[ModuleRegistry::STATE_BROKEN] ?? 0)
            + ($moduleStates[ModuleRegistry::STATE_INCOMPATIBLE] ?? 0);

        return $this->adminData('dashboard', [
            'text' => $text,
            'system' => [
                'php' => PHP_VERSION,
                'theme' => (string) $system['template'],
                'moduleApi' => ModuleRuntime::CORE_MODULE_API,
            ],
            'integrations' => [
                'database' => $database,
                'api' => $api,
            ],
            'servers' => $servers,
            'serversError' => $serversError,
            'serversErrorDetail' => $serversErrorDetail,
            'modules' => [
                'total' => count($modules),
                'enabled' => $moduleStates[ModuleRegistry::STATE_ENABLED] ?? 0,
                'inactive' => ($moduleStates[ModuleRegistry::STATE_INSTALLED] ?? 0)
                    + ($moduleStates[ModuleRegistry::STATE_DISABLED] ?? 0),
                'problems' => $problems,
            ],
        ]);
    }
}
