<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace MyOpenMuWeb\Wallet\Page;

use App\Core\Adapter\PageAdapter;
use MyOpenMuWeb\Wallet\WalletRepository;

final class WalletPage extends PageAdapter
{
    public function getInfo(): array
    {
        $user = $this->requireUser();
        $accountId = (string) ($user['id'] ?? '');
        $repository = new WalletRepository($this->app->database);
        $translator = $this->app->translator;

        $labels = $translator->get('page', [], 'myopenmuweb.wallet');
        if (!is_array($labels)) {
            $labels = [];
        }

        return [
            'labels' => $labels,
            'balances' => $repository->balancesForAccount($accountId),
            'history' => $repository->recentForAccount($accountId, 20),
        ];
    }
}
