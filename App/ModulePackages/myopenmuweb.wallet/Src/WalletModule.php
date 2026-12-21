<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace MyOpenMuWeb\Wallet;

use App\Core\Module\{ModuleContext, ModuleInterface, ModuleLifecycleContext};
use App\Core\Registry\MenuItem;
use App\Core\Routing\Route;
use MyOpenMuWeb\Wallet\Admin\WalletAdminPage;
use MyOpenMuWeb\Wallet\Page\WalletPage;
use MyOpenMuWeb\Wallet\Translation\Translations;

final class WalletModule implements ModuleInterface
{
    public const ID = 'myopenmuweb.wallet';

    public function id(): string
    {
        return self::ID;
    }

    public function coreApiVersion(): int
    {
        return 3;
    }

    public function register(ModuleContext $context): void
    {
        $extensions = $context->extensions();
        $extensions->translations(45, Translations::english());
        $extensions->translations(570, Translations::russian());
        $extensions->templates();
        $extensions->provide('wallet', WalletService::fromDatabase($context->database()));

        $menu = (string) $context->translator()->get('menu', 'Wallet', self::ID);

        $extensions->menu('account.user', new MenuItem(self::ID . '.account', '/account/wallet', 30, true, $menu));
        $extensions->menu('admin.extensions', new MenuItem(self::ID, 'wallet/currencies', 10, false, $menu));

        $extensions->route(new Route(
            self::ID . '.account',
            ['GET', 'HEAD'],
            '/account/wallet',
            Route::PAGE,
            \App\Pages\Account::class,
            'account',
            self::ID . '.account',
            WalletPage::class,
            'Wallet.html',
            self::ID
        ));
        $extensions->route(new Route(
            self::ID . '.admin.default',
            ['GET', 'HEAD'],
            $context->adminPath('wallet'),
            Route::PAGE,
            WalletAdminPage::class,
            'admin',
            null,
            null,
            'Admin/Wallet.html',
            self::ID,
            true
        ));
        $extensions->route(new Route(
            self::ID . '.admin',
            ['GET', 'HEAD', 'POST'],
            $context->adminPath('wallet/{section}'),
            Route::PAGE,
            WalletAdminPage::class,
            'admin',
            null,
            null,
            'Admin/Wallet.html',
            self::ID,
            true
        ));
    }

    public function activate(ModuleLifecycleContext $context): void
    {
    }

    public function deactivate(ModuleLifecycleContext $context): void
    {
    }
}
