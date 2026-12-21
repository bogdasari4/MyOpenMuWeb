<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Pages;

use App\Alert;
use App\Core\Adapter\PageAdapter;

final class Account extends PageAdapter
{
    public function getInfo(): array
    {
        $this->requireUser('/');
        $subpage = $this->route->route->subPageName ?? 'information';

        foreach ($this->app->menus->groups('account', true) as $group => $items) {
            if (!isset($items[$subpage])) {
                continue;
            }

            $section = substr($group, strlen('account.'));
            if ($section === 'character' && !$this->app->session->hasSelectedCharacter()) {
                throw new Alert(0x3c9, 'info');
            }

            $nav = [];
            foreach ($items as $id => $item) {
                $nav[$id] = [
                    'active' => $subpage === $id ? 'active' : '',
                    'link' => $item['link'],
                    'name' => ($item['name'] ?? null)
                        ?: $this->text('body.block.accountMenu.nav.' . $section . '.' . $id, ''),
                ];
            }

            return [
                'text' => $this->text('body.page.account.' . $subpage, []),
                'nav' => $nav,
            ];
        }

        throw new \LogicException('Account route has no matching menu item: ' . $subpage);
    }
}
