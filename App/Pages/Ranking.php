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

final class Ranking extends PageAdapter
{
    public function getInfo(): array
    {
        $subpage = $this->route->route->subPageName ?? 'character';
        $nav = [];
        foreach ($this->app->menus->items('ranking', $this->app->session->hasUser()) as $id => $item) {
            $nav[$id] = [
                'active' => $subpage === $id ? 'active' : '',
                'link' => $item['link'],
                'name' => ($item['name'] ?? null)
                    ?: $this->text('body.page.ranking.' . $id . '.subtitle', ''),
            ];
        }

        return [
            'text' => $this->text('body.page.ranking.' . $subpage, []),
            'nav' => $nav,
        ];
    }
}
