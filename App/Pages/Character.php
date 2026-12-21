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

final class Character extends PageAdapter
{
    public function getInfo(): array
    {
        $name = trim((string) $this->parameter('name', ''));
        if ($name === '') {
            $this->redirect('/ranking');
        }

        $config = $this->pageConfig();
        $config['cache']['setName'] = sprintf((string) $config['cache']['setName'], $name);
        $info = $this->cache($config)->get(
            fn(array $_config): array => $this->app->character->fullCharacterInfo($name)
        );
        if ($info === []) {
            $this->redirect('/ranking');
        }

        return [
            'text' => $this->text('body.page.character', []),
            'info' => $info,
        ];
    }
}
