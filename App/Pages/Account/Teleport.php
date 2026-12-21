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
use App\Core\Component\Validations;

final class Teleport extends PageAdapter
{
    use Validations;

    public function getInfo(): array
    {
        $user = $this->requireUser();
        $character = $this->requireSelectedCharacter();

        if ($this->app->request->isMethod('POST')) {
            $teleport = $this->app->request->postArray('teleport');
            $teleport = $teleport === null ? null : $this->requireStringFields($teleport, ['warp']);
            if ($teleport === null || !ctype_digit(trim($teleport['warp']))) {
                throw new Alert(0x2f2, 'warning', '/account/teleport');
            }

            $this->app->character->teleport(
                (string) $user['id'],
                (string) $character['id'],
                (int) trim($teleport['warp'])
            );
        }

        return [
            'destination' => $this->app->character->publicTeleportDestinations(
                (string) $user['id'],
                (string) $character['id']
            ),
        ];
    }
}
