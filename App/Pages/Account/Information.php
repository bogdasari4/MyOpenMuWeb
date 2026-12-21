<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Pages\Account;

use App\Core\Adapter\PageAdapter;

final class Information extends PageAdapter
{
    public function getInfo(): array
    {
        $user = $this->requireUser();
        $characters = $this->app->account->characters((string) $user['id']);

        $data = $user;
        $data['chars'] = [];
        foreach ($characters as $character) {
            $data['chars'][] = (string) $character['name'];
        }

        if ($characters !== [] && !$this->app->session->hasSelectedCharacter()) {
            $this->app->session->selectCharacter([
                'id' => $characters[0]['id'],
                'name' => $characters[0]['name'],
            ]);
        }

        $data['email'] = $data['email'] ?? $this->text('body.page.account.information.emailempty', '');
        return $data;
    }
}
