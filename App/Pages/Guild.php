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

final class Guild extends PageAdapter
{
    public function getInfo(): array
    {
        $name = trim((string) $this->parameter('name', ''));
        if ($name === '') {
            $this->redirect('/ranking/guild');
        }

        $config = $this->pageConfig();
        $config['cache']['setName'] = sprintf((string) $config['cache']['setName'], $name);
        $info = $this->cache($config)->get(
            fn(array $_config): array => $this->app->guild->fullGuildInformation($name)
        );
        if ($info === []) {
            $this->redirect('/ranking/guild');
        }

        return [
            'text' => $this->text('body.page.guild', []),
            'info' => $info,
        ];
    }
}
