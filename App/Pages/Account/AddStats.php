<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Pages\Account;

use App\Alert;
use App\Core\Adapter\PageAdapter;

final class AddStats extends PageAdapter
{
    public function getInfo(): array
    {
        $user = $this->requireUser();
        $character = $this->requireSelectedCharacter();
        $config = $this->app->config->get('account')['addstats'];

        $input = null;
        if ($this->app->request->isMethod('POST')) {
            $input = $this->app->request->postArray('addstats');
            if ($input === null) {
                throw new Alert(0x2f2, 'warning', '/account/addstats');
            }
        }

        $data = $this->app->character->addStats(
            (string) $user['id'],
            (string) $character['id'],
            $config,
            $input
        );
        $data['config'] = $config;

        return $data;
    }
}
