<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace MyOpenMuWeb\Wallet;

use App\Core\Module\ModuleDatabaseOwnership;

final class WalletTables
{
    public const PREFIX = 'Wallet';

    public static function currency(): string
    {
        return self::table('Currency');
    }

    public static function balance(): string
    {
        return self::table('Balance');
    }

    public static function ledger(): string
    {
        return self::table('Ledger');
    }

    private static function table(string $suffix): string
    {
        return ModuleDatabaseOwnership::tableName(self::PREFIX, $suffix);
    }
}
