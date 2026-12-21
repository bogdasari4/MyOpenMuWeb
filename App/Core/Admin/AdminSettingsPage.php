<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Admin;

use App\Core\Http\HttpException;

final class AdminSettingsPage extends AdminPage
{
    private const SECTIONS = ['general', 'openmu', 'blocks', 'cache', 'languages', 'scheduler', 'access'];

    public function getInfo(): array
    {
        $this->requireAdmin();
        if ($this->app->settings === null) {
            throw new \LogicException('System settings are unavailable before installation.');
        }
        if ($this->route->route->name === 'admin.settings.default') {
            $this->redirect($this->adminPath('settings/general'));
        }

        $section = (string) $this->parameter('section', '');
        if (!in_array($section, self::SECTIONS, true)) {
            throw new HttpException(404, (string) $this->app->translator->get('http.notFound', 'Not found.'));
        }

        $error = null;
        if ($this->app->request->isMethod('POST')) {
            try {
                $this->save($section);
            } catch (\InvalidArgumentException|\RuntimeException $exception) {
                $error = $this->errorMessage($exception->getMessage());
            }
        }

        return $this->adminData('settings.' . $section, [
            'settings' => [
                'section' => $section,
                'error' => $error,
                'data' => $this->data($section),
                'text' => $this->app->translator->get('admin.settings', []),
            ],
        ]);
    }

    private function save(string $section): void
    {
        if ($section === 'general') {
            $this->app->settings->saveGeneral(
                $this->app->request->postString('template'),
                $this->app->request->postString('timezone')
            );
            $this->redirect($this->adminPath('settings/general'), 303);
        }

        if ($section === 'openmu') {
            $this->app->settings->saveOpenMu(
                $this->app->request->postString('baseUrl'),
                $this->app->request->postString('apiKey'),
                $this->app->request->postString('gameServerHost')
            );
            $this->redirect($this->adminPath('settings/openmu'), 303);
        }

        if ($section === 'blocks') {
            $action = $this->app->request->postString('action', 'blocks');
            if ($action === 'blocks') {
                $this->app->settings->saveBlocks([
                    'accountMenu' => $this->app->request->hasPost('accountMenu'),
                    'serverInfo' => $this->app->request->hasPost('serverInfo'),
                    'siginForm' => $this->app->request->hasPost('siginForm'),
                    'rankingInfo' => $this->app->request->hasPost('rankingInfo'),
                ], $this->app->request->postString('rankingInfoRows'));
            } elseif ($action === 'cache-serverInfo') {
                $this->app->settings->saveBlockCacheLifetime(
                    'serverInfo',
                    $this->app->request->hasPost('inherit'),
                    $this->app->request->postString('lifetime')
                );
            } elseif ($action === 'cache-rankingInfo') {
                $this->app->settings->saveBlockCacheLifetime(
                    'rankingInfo',
                    $this->app->request->hasPost('inherit'),
                    $this->app->request->postString('lifetime')
                );
            } else {
                throw new \InvalidArgumentException('admin.settings.errors.invalidAction');
            }
            $this->redirect($this->adminPath('settings/blocks'), 303);
        }

        if ($section === 'cache') {
            $action = $this->app->request->postString('action');
            if ($action === 'save') {
                $this->app->settings->saveCacheDefaultLifetime($this->app->request->postString('defaultLifetime'));
            } elseif ($action === 'prune') {
                if (!$this->app->cache->prune()) {
                    throw new \RuntimeException('admin.settings.errors.cachePruneFailed');
                }
            } elseif ($action === 'clear') {
                if (!$this->app->cache->clear()) {
                    throw new \RuntimeException('admin.settings.errors.cacheClearFailed');
                }
            } else {
                throw new \InvalidArgumentException('admin.settings.errors.invalidAction');
            }
            $this->redirect($this->adminPath('settings/cache'), 303);
        }

        if ($section === 'languages') {
            $this->app->settings->saveLanguages(
                $this->app->request->postString('language'),
                $this->app->request->postString('cookieLifetime')
            );
            $this->redirect($this->adminPath('settings/languages'), 303);
        }

        if ($section === 'scheduler') {
            $this->app->settings->saveSchedulerMode($this->app->request->postString('mode'));
            $this->redirect($this->adminPath('settings/scheduler'), 303);
        }

        if ($section === 'access') {
            $action = $this->app->request->postString('action');
            if ($action === 'rate-limit') {
                $this->app->settings->saveAdminRateLimit(
                    $this->app->request->postString('limit'),
                    $this->app->request->postString('window')
                );
                $this->redirect($this->adminPath('settings/access'), 303);
            }
            if ($action !== 'rotate-path' || $this->app->request->postString('confirm') !== '1') {
                throw new \InvalidArgumentException('admin.settings.errors.confirmAdminPathRotation');
            }
            $newPath = $this->app->settings->rotateAdminPath();
            $this->redirect($newPath . '/settings/access', 303);
        }
    }

    private function data(string $section): array
    {
        return match ($section) {
            'general' => $this->app->settings->general(),
            'openmu' => $this->app->settings->openMu(),
            'blocks' => $this->app->settings->blocks(),
            'cache' => $this->app->settings->cache(),
            'languages' => $this->app->settings->languages(),
            'scheduler' => $this->schedulerData(),
            'access' => $this->app->settings->access(),
            default => throw new \LogicException('Unknown settings section.'),
        };
    }

    private function schedulerData(): array
    {
        $settings = $this->app->settings->scheduler();
        $runtime = $this->app->scheduler->status();
        $cronHeartbeat = $runtime['heartbeat']['cron'];

        return [
            'mode' => $settings['mode'],
            'cronCommand' => $settings['cronCommand'],
            'error' => $runtime['error'],
            'cronHeartbeat' => $cronHeartbeat,
            'cronHealthy' => is_int($cronHeartbeat) && (time() - $cronHeartbeat) <= 180,
            'tasks' => $runtime['tasks'],
        ];
    }

    private function errorMessage(string $message): string
    {
        return str_starts_with($message, 'admin.settings.') || str_starts_with($message, 'install.')
            ? $this->app->translator->format($message, [], $message)
            : $message;
    }
}
