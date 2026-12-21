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

final class Reset extends PageAdapter
{
    public function getInfo(): array
    {
        $user = $this->requireUser();
        $character = $this->requireSelectedCharacter();
        $execute = $this->app->request->isMethod('POST');

        if ($execute && !is_scalar($this->app->request->post('reset'))) {
            throw new Alert(0x2f2, 'warning', '/account/reset');
        }

        return $this->app->character->reset(
            (string) $user['id'],
            (string) $character['id'],
            $this->app->config->get('account')['reset'],
            $execute
        );
    }
}
