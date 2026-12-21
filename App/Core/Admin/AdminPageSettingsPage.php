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

final class AdminPageSettingsPage extends AdminPage
{
    private const PAGES = [
        'main',
        'ranking-character',
        'ranking-guild',
        'downloads',
        'about',
        'character',
        'guild',
        'signin',
        'signup',
        'change-password',
        'reset',
        'addstats',
        'teleport',
    ];

    public function getInfo(): array
    {
        $this->requireAdmin();
        if ($this->app->settings === null) {
            throw new \LogicException('System settings are unavailable before installation.');
        }
        if ($this->route->route->name === 'admin.settings.pages.default') {
            $this->redirect($this->adminPath('settings/pages/main'));
        }

        $page = (string) $this->parameter('page', '');
        if (!in_array($page, self::PAGES, true)) {
            throw new HttpException(404, (string) $this->app->translator->get('http.notFound', 'Not found.'));
        }

        $error = null;
        if ($this->app->request->isMethod('POST')) {
            try {
                $this->save($page);
            } catch (\InvalidArgumentException|\RuntimeException $exception) {
                $message = $exception->getMessage();
                $error = str_starts_with($message, 'admin.settings.')
                    ? (string) $this->app->translator->get($message, $message)
                    : $message;
            }
        }

        $data = $this->data($page);
        if ($page === 'reset') {
            $data['classLabels'] = $this->app->character->resetClassLabels($data['classIds']);
        } elseif ($page === 'teleport') {
            $catalog = $this->app->character->adminTeleportOptions($data['warps']);
            $data['catalogAvailable'] = $catalog['available'];
            $data['options'] = $catalog['options'];
        }

        $active = match ($page) {
            'downloads' => 'downloads',
            'main' => 'news',
            default => 'settings.pages',
        };

        return $this->adminData($active, [
            'pageSettings' => [
                'page' => $page,
                'error' => $error,
                'data' => $data,
                'tabs' => $this->tabs(),
                'text' => $this->app->translator->get('admin.pageSettings', []),
            ],
        ]);
    }

    private function save(string $page): void
    {
        $action = $this->app->request->postString('action', 'content');
        if ($action === 'cache') {
            $this->app->settings->savePageCacheLifetime(
                $this->cacheId($page),
                $this->app->request->hasPost('inherit'),
                $this->app->request->postString('lifetime')
            );
            $this->redirect($this->adminPath('settings/pages/' . $page), 303);
        }

        match ($page) {
            'main' => $this->app->settings->savePageMain($this->app->request->postArray('news') ?? []),
            'ranking-character' => $this->app->settings->savePageRankingCharacter($this->app->request->postString('rows')),
            'ranking-guild' => $this->app->settings->savePageRankingGuild($this->app->request->postString('rows')),
            'downloads' => $this->app->settings->savePageDownloads($this->app->request->postArray('groups') ?? []),
            'signin' => $this->app->settings->savePageSignIn($this->flatInput()),
            'signup' => $this->app->settings->savePageSignUp($this->flatInput()),
            'change-password' => $this->app->settings->savePageChangePassword($this->flatInput()),
            'reset' => $this->app->settings->savePageReset($this->app->request->postArray('requirements') ?? []),
            'addstats' => $this->app->settings->savePageAddStats($this->flatInput()),
            'teleport' => $this->app->settings->savePageTeleport($this->app->request->postArray('warps') ?? []),
            'about', 'character', 'guild' => throw new \InvalidArgumentException('admin.settings.errors.invalidAction'),
            default => throw new \LogicException('Unknown page settings target.'),
        };

        $this->redirect($this->adminPath('settings/pages/' . $page), 303);
    }

    private function data(string $page): array
    {
        return match ($page) {
            'main' => $this->app->settings->pageMain(),
            'ranking-character' => $this->app->settings->pageRankingCharacter(),
            'ranking-guild' => $this->app->settings->pageRankingGuild(),
            'downloads' => $this->app->settings->pageDownloads(),
            'about' => $this->app->settings->pageCacheOnly('about'),
            'character' => $this->app->settings->pageCacheOnly('character'),
            'guild' => $this->app->settings->pageCacheOnly('guild'),
            'signin' => $this->app->settings->pageSignIn(),
            'signup' => $this->app->settings->pageSignUp(),
            'change-password' => $this->app->settings->pageChangePassword(),
            'reset' => $this->app->settings->pageReset(),
            'addstats' => $this->app->settings->pageAddStats(),
            'teleport' => $this->app->settings->pageTeleport(),
            default => throw new \LogicException('Unknown page settings target.'),
        };
    }

    private function tabs(): array
    {
        $labels = $this->app->translator->get('admin.pageSettings.tabs', []);
        $result = [];
        foreach (self::PAGES as $id) {
            $result[] = [
                'id' => $id,
                'name' => is_array($labels) ? (string) ($labels[$id] ?? $id) : $id,
                'link' => $this->adminPath('settings/pages/' . $id),
            ];
        }
        return $result;
    }

    private function cacheId(string $page): string
    {
        return match ($page) {
            'main' => 'main',
            'ranking-character' => 'ranking.character',
            'ranking-guild' => 'ranking.guild',
            'about', 'character', 'guild' => $page,
            default => throw new \InvalidArgumentException('admin.settings.errors.invalidCacheTarget'),
        };
    }

    private function flatInput(): array
    {
        $input = [];
        foreach (['loginMin', 'loginMax', 'passwordMin', 'passwordMax', 'emailMin', 'emailMax', 'accountLimit', 'ipLimit', 'limit', 'window', 'strength', 'agility', 'vitality', 'energy', 'leadership'] as $key) {
            $input[$key] = $this->app->request->postString($key);
        }
        return $input;
    }
}
