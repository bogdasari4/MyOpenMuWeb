<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace MyOpenMuWeb\Wallet\Migration;

use App\Core\Module\{ModuleLifecycleContext, ModuleMigrationInterface};

final class CreateWallet implements ModuleMigrationInterface
{
    public function up(ModuleLifecycleContext $context): void
    {
        $currency = $context->table('Currency');
        $balance = $context->table('Balance');
        $ledger = $context->table('Ledger');
        $database = $context->database();

        $database->execute(
            'CREATE TABLE ' . $currency . ' ('
            . '"Code" varchar(32) PRIMARY KEY, '
            . '"Name" varchar(64) NOT NULL, '
            . '"Symbol" varchar(16) NULL, '
            . '"Enabled" boolean NOT NULL DEFAULT TRUE, '
            . '"CreatedAt" timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP, '
            . '"UpdatedAt" timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP, '
            . "CONSTRAINT \"WalletCurrencyCodeFormat\" CHECK (\"Code\" ~ '^[a-z][a-z0-9_]{0,31}$')"
            . ')'
        );

        $database->execute(
            'CREATE TABLE ' . $balance . ' ('
            . '"AccountId" uuid NOT NULL, '
            . '"CurrencyCode" varchar(32) NOT NULL, '
            . '"Balance" bigint NOT NULL DEFAULT 0, '
            . '"UpdatedAt" timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP, '
            . 'PRIMARY KEY ("AccountId", "CurrencyCode"), '
            . 'CONSTRAINT "WalletBalanceNonNegative" CHECK ("Balance" >= 0), '
            . 'CONSTRAINT "WalletBalanceCurrencyFk" FOREIGN KEY ("CurrencyCode") REFERENCES ' . $currency . '("Code") ON UPDATE RESTRICT ON DELETE RESTRICT'
            . ')'
        );

        $database->execute(
            'CREATE TABLE ' . $ledger . ' ('
            . '"Id" bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY, '
            . '"AccountId" uuid NOT NULL, '
            . '"CurrencyCode" varchar(32) NOT NULL, '
            . '"Amount" bigint NOT NULL, '
            . '"BalanceAfter" bigint NOT NULL, '
            . '"Reference" varchar(191) NOT NULL UNIQUE, '
            . '"Source" varchar(128) NOT NULL, '
            . "\"Reason\" varchar(255) NOT NULL DEFAULT '', "
            . '"CreatedAt" timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP, '
            . 'CONSTRAINT "WalletLedgerAmountNonZero" CHECK ("Amount" <> 0), '
            . 'CONSTRAINT "WalletLedgerBalanceNonNegative" CHECK ("BalanceAfter" >= 0), '
            . 'CONSTRAINT "WalletLedgerCurrencyFk" FOREIGN KEY ("CurrencyCode") REFERENCES ' . $currency . '("Code") ON UPDATE RESTRICT ON DELETE RESTRICT'
            . ')'
        );

        $database->execute('CREATE INDEX "WalletLedgerAccountCreatedIdx" ON ' . $ledger . ' ("AccountId", "CreatedAt" DESC)');
        $database->execute('CREATE INDEX "WalletLedgerCurrencyCreatedIdx" ON ' . $ledger . ' ("CurrencyCode", "CreatedAt" DESC)');
        $database->execute('CREATE INDEX "WalletLedgerSourceCreatedIdx" ON ' . $ledger . ' ("Source", "CreatedAt" DESC)');
    }
}
