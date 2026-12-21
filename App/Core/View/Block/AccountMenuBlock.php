<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\View\Block;

use App\Core\ApplicationContext;
use App\Core\Routing\RouteMatch;
use App\Core\View\BlockProvider;

final class AccountMenuBlock implements BlockProvider
{
    public function data(ApplicationContext $app, ?RouteMatch $route, array $_config): ?array
    {
        if (!$app->session->hasUser()) {
            return null;
        }

        $text = $app->translator->get('body.block.accountMenu', []);
        $selected = $app->session->selectedCharacter();
        $text['characterSelect'] = $selected !== null
            ? (string) ($selected['name'] ?? '')
            : $app->translator->get('body.block.accountMenu.charNotSelect', '');

        $active = $route?->route->subPageName ?? 'information';
        $nav = [];
        foreach ($app->menus->groups('account', true) as $group => $items) {
            $section = substr($group, strlen('account.'));
            foreach ($items as $id => $item) {
                $nav[$section][$id] = [
                    'active' => $active === $id ? 'active' : '',
                    'link' => $item['link'],
                    'name' => ($item['name'] ?? null)
                        ?: $app->translator->get('body.block.accountMenu.nav.' . $section . '.' . $id, ''),
                ];
            }
        }

        return ['text' => $text, 'nav' => $nav];
    }
}
