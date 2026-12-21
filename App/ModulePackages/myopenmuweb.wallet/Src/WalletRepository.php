<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace MyOpenMuWeb\Wallet;

use App\Core\Database\Database;

final readonly class WalletRepository
{
    public function __construct(private Database $database)
    {
    }

    /** @return list<array{code:string,name:string,symbol:?string,enabled:bool}> */
    public function currencies(bool $enabledOnly = false): array
    {
        $sql = 'SELECT "Code" AS code, "Name" AS name, "Symbol" AS symbol, "Enabled" AS enabled FROM '
            . WalletTables::currency();
        if ($enabledOnly) {
            $sql .= ' WHERE "Enabled" = TRUE';
        }
        $sql .= ' ORDER BY "Name", "Code"';

        return array_map(static fn(array $row): array => [
            'code' => (string) $row['code'],
            'name' => (string) $row['name'],
            'symbol' => $row['symbol'] === null ? null : (string) $row['symbol'],
            'enabled' => filter_var($row['enabled'], FILTER_VALIDATE_BOOL),
        ], $this->database->fetchAll($sql));
    }

    /** @return list<array{code:string,name:string,symbol:?string,enabled:bool,balanceCount:int,ledgerCount:int}> */
    public function currenciesWithUsage(): array
    {
        $rows = $this->database->fetchAll(
            'SELECT c."Code" AS code, c."Name" AS name, c."Symbol" AS symbol, c."Enabled" AS enabled, '
            . 'COALESCE(b.balance_count, 0) AS balance_count, COALESCE(l.ledger_count, 0) AS ledger_count '
            . 'FROM ' . WalletTables::currency() . ' c '
            . 'LEFT JOIN (SELECT "CurrencyCode", COUNT(*) AS balance_count FROM ' . WalletTables::balance()
            . ' GROUP BY "CurrencyCode") b ON b."CurrencyCode" = c."Code" '
            . 'LEFT JOIN (SELECT "CurrencyCode", COUNT(*) AS ledger_count FROM ' . WalletTables::ledger()
            . ' GROUP BY "CurrencyCode") l ON l."CurrencyCode" = c."Code" '
            . 'ORDER BY c."Name", c."Code"'
        );

        return array_map(static fn(array $row): array => [
            'code' => (string) $row['code'],
            'name' => (string) $row['name'],
            'symbol' => $row['symbol'] === null ? null : (string) $row['symbol'],
            'enabled' => filter_var($row['enabled'], FILTER_VALIDATE_BOOL),
            'balanceCount' => (int) $row['balance_count'],
            'ledgerCount' => (int) $row['ledger_count'],
        ], $rows);
    }

    public function currency(string $code, string $lock = ''): array|false
    {
        if (!in_array($lock, ['', 'share', 'update'], true)) {
            throw new \InvalidArgumentException('Invalid wallet currency lock mode.');
        }

        $sql = 'SELECT "Code" AS code, "Name" AS name, "Symbol" AS symbol, "Enabled" AS enabled FROM '
            . WalletTables::currency() . ' WHERE "Code" = :code';
        if ($lock === 'share') {
            $sql .= ' FOR SHARE';
        } elseif ($lock === 'update') {
            $sql .= ' FOR UPDATE';
        }
        return $this->database->fetchOne($sql, ['code' => $code]);
    }

    public function createCurrency(string $code, string $name, ?string $symbol): void
    {
        $this->database->execute(
            'INSERT INTO ' . WalletTables::currency()
            . ' ("Code", "Name", "Symbol", "Enabled", "CreatedAt", "UpdatedAt") '
            . 'VALUES (:code, :name, :symbol, TRUE, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)',
            ['code' => $code, 'name' => $name, 'symbol' => $symbol]
        );
    }

    public function updateCurrency(string $code, string $name, ?string $symbol, bool $enabled): int
    {
        return $this->database->execute(
            'UPDATE ' . WalletTables::currency()
            . ' SET "Name" = :name, "Symbol" = :symbol, "Enabled" = :enabled, "UpdatedAt" = CURRENT_TIMESTAMP '
            . 'WHERE "Code" = :code',
            ['name' => $name, 'symbol' => $symbol, 'enabled' => $enabled, 'code' => $code]
        );
    }

    public function deleteCurrency(string $code): int
    {
        return $this->database->execute(
            'DELETE FROM ' . WalletTables::currency() . ' WHERE "Code" = :code',
            ['code' => $code]
        );
    }

    /** @return array{balances:int,ledger:int} */
    public function currencyUsage(string $code): array
    {
        $balance = $this->database->fetchOne(
            'SELECT COUNT(*) AS count FROM ' . WalletTables::balance() . ' WHERE "CurrencyCode" = :code',
            ['code' => $code]
        );
        $ledger = $this->database->fetchOne(
            'SELECT COUNT(*) AS count FROM ' . WalletTables::ledger() . ' WHERE "CurrencyCode" = :code',
            ['code' => $code]
        );
        return [
            'balances' => $balance === false ? 0 : (int) $balance['count'],
            'ledger' => $ledger === false ? 0 : (int) $ledger['count'],
        ];
    }

    public function accountExists(string $accountId): bool
    {
        return $this->database->fetchOne(
            'SELECT 1 FROM data."Account" WHERE "Id" = :account_id',
            ['account_id' => $accountId]
        ) !== false;
    }

    public function accountByLogin(string $login): array|false
    {
        return $this->database->fetchOne(
            'SELECT "Id" AS id, "LoginName" AS login_name FROM data."Account" WHERE "LoginName" = :login_name',
            ['login_name' => $login]
        );
    }

    public function ensureBalance(string $accountId, string $currency): void
    {
        $this->database->execute(
            'INSERT INTO ' . WalletTables::balance()
            . ' ("AccountId", "CurrencyCode", "Balance", "UpdatedAt") '
            . 'VALUES (:account_id, :currency, 0, CURRENT_TIMESTAMP) '
            . 'ON CONFLICT ("AccountId", "CurrencyCode") DO NOTHING',
            ['account_id' => $accountId, 'currency' => $currency]
        );
    }

    public function balance(string $accountId, string $currency, bool $forUpdate = false): ?int
    {
        $sql = 'SELECT "Balance" AS balance FROM ' . WalletTables::balance()
            . ' WHERE "AccountId" = :account_id AND "CurrencyCode" = :currency';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }
        $row = $this->database->fetchOne($sql, ['account_id' => $accountId, 'currency' => $currency]);
        return $row === false ? null : (int) $row['balance'];
    }

    public function updateBalance(string $accountId, string $currency, int $balance): int
    {
        return $this->database->execute(
            'UPDATE ' . WalletTables::balance()
            . ' SET "Balance" = :balance, "UpdatedAt" = CURRENT_TIMESTAMP '
            . 'WHERE "AccountId" = :account_id AND "CurrencyCode" = :currency',
            ['balance' => $balance, 'account_id' => $accountId, 'currency' => $currency]
        );
    }

    public function ledgerByReference(string $reference): array|false
    {
        return $this->database->fetchOne(
            'SELECT "Id" AS id, "AccountId" AS account_id, "CurrencyCode" AS currency, "Amount" AS amount, '
            . '"Source" AS source, "Reference" AS reference FROM ' . WalletTables::ledger()
            . ' WHERE "Reference" = :reference',
            ['reference' => $reference]
        );
    }

    public function insertLedger(
        string $accountId,
        string $currency,
        int $amount,
        int $balanceAfter,
        string $reference,
        string $source,
        string $reason
    ): string {
        $row = $this->database->fetchOne(
            'INSERT INTO ' . WalletTables::ledger()
            . ' ("AccountId", "CurrencyCode", "Amount", "BalanceAfter", "Reference", "Source", "Reason", "CreatedAt") '
            . 'VALUES (:account_id, :currency, :amount, :balance_after, :reference, :source, :reason, CURRENT_TIMESTAMP) '
            . 'RETURNING "Id" AS id',
            [
                'account_id' => $accountId,
                'currency' => $currency,
                'amount' => $amount,
                'balance_after' => $balanceAfter,
                'reference' => $reference,
                'source' => $source,
                'reason' => $reason,
            ]
        );
        if ($row === false || !isset($row['id'])) {
            throw new \RuntimeException('Wallet ledger insert did not return an operation id.');
        }
        return (string) $row['id'];
    }

    /** @return list<array{code:string,name:string,symbol:?string,enabled:bool,balance:int}> */
    public function balancesForAccount(string $accountId, bool $showDisabledWithBalance = true): array
    {
        $sql = 'SELECT c."Code" AS code, c."Name" AS name, c."Symbol" AS symbol, c."Enabled" AS enabled, '
            . 'COALESCE(b."Balance", 0) AS balance FROM ' . WalletTables::currency() . ' c '
            . 'LEFT JOIN ' . WalletTables::balance() . ' b ON b."CurrencyCode" = c."Code" AND b."AccountId" = :account_id';
        if ($showDisabledWithBalance) {
            $sql .= ' WHERE c."Enabled" = TRUE OR COALESCE(b."Balance", 0) <> 0';
        } else {
            $sql .= ' WHERE c."Enabled" = TRUE';
        }
        $sql .= ' ORDER BY c."Name", c."Code"';

        return array_map(static fn(array $row): array => [
            'code' => (string) $row['code'],
            'name' => (string) $row['name'],
            'symbol' => $row['symbol'] === null ? null : (string) $row['symbol'],
            'enabled' => filter_var($row['enabled'], FILTER_VALIDATE_BOOL),
            'balance' => (int) $row['balance'],
        ], $this->database->fetchAll($sql, ['account_id' => $accountId]));
    }

    /** @return list<array{id:string,currency:string,currencyName:string,currencySymbol:?string,amount:int,balanceAfter:int,source:string,reason:string,createdAt:string}> */
    public function recentForAccount(string $accountId, int $limit = 20): array
    {
        $limit = max(1, min(100, $limit));
        $rows = $this->database->fetchAll(
            'SELECT l."Id" AS id, l."CurrencyCode" AS currency, c."Name" AS currency_name, c."Symbol" AS currency_symbol, '
            . 'l."Amount" AS amount, l."BalanceAfter" AS balance_after, l."Source" AS source, l."Reason" AS reason, '
            . 'l."CreatedAt" AS created_at FROM ' . WalletTables::ledger() . ' l '
            . 'JOIN ' . WalletTables::currency() . ' c ON c."Code" = l."CurrencyCode" '
            . 'WHERE l."AccountId" = :account_id ORDER BY l."CreatedAt" DESC, l."Id" DESC LIMIT ' . $limit,
            ['account_id' => $accountId]
        );
        return array_map(static fn(array $row): array => [
            'id' => (string) $row['id'],
            'currency' => (string) $row['currency'],
            'currencyName' => (string) $row['currency_name'],
            'currencySymbol' => $row['currency_symbol'] === null ? null : (string) $row['currency_symbol'],
            'amount' => (int) $row['amount'],
            'balanceAfter' => (int) $row['balance_after'],
            'source' => (string) $row['source'],
            'reason' => (string) ($row['reason'] ?? ''),
            'createdAt' => (string) $row['created_at'],
        ], $rows);
    }

    /** @return list<array{id:string,login:string,currency:string,currencyName:string,currencySymbol:?string,amount:int,balanceAfter:int,source:string,reference:string,reason:string,createdAt:string}> */
    public function history(?string $accountId, string $currency, string $source, string $reference, int $limit, int $offset): array
    {
        $conditions = [];
        $params = [];
        if ($accountId !== null) {
            $conditions[] = 'l."AccountId" = :account_id';
            $params['account_id'] = $accountId;
        }
        if ($currency !== '') {
            $conditions[] = 'l."CurrencyCode" = :currency';
            $params['currency'] = $currency;
        }
        if ($source !== '') {
            $conditions[] = 'l."Source" = :source';
            $params['source'] = $source;
        }
        if ($reference !== '') {
            $conditions[] = 'l."Reference" = :reference';
            $params['reference'] = $reference;
        }

        $sql = 'SELECT l."Id" AS id, COALESCE(a."LoginName", l."AccountId"::text) AS login, '
            . 'l."CurrencyCode" AS currency, c."Name" AS currency_name, c."Symbol" AS currency_symbol, '
            . 'l."Amount" AS amount, l."BalanceAfter" AS balance_after, l."Source" AS source, '
            . 'l."Reference" AS reference, l."Reason" AS reason, l."CreatedAt" AS created_at '
            . 'FROM ' . WalletTables::ledger() . ' l '
            . 'JOIN ' . WalletTables::currency() . ' c ON c."Code" = l."CurrencyCode" '
            . 'LEFT JOIN data."Account" a ON a."Id" = l."AccountId"';
        if ($conditions !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $conditions);
        }
        $sql .= ' ORDER BY l."Id" DESC LIMIT ' . max(1, min(100, $limit)) . ' OFFSET ' . max(0, $offset);

        return array_map(static fn(array $row): array => [
            'id' => (string) $row['id'],
            'login' => (string) $row['login'],
            'currency' => (string) $row['currency'],
            'currencyName' => (string) $row['currency_name'],
            'currencySymbol' => $row['currency_symbol'] === null ? null : (string) $row['currency_symbol'],
            'amount' => (int) $row['amount'],
            'balanceAfter' => (int) $row['balance_after'],
            'source' => (string) $row['source'],
            'reference' => (string) $row['reference'],
            'reason' => (string) ($row['reason'] ?? ''),
            'createdAt' => (string) $row['created_at'],
        ], $this->database->fetchAll($sql, $params));
    }
}
