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
use MyOpenMuWeb\Wallet\Contract\WalletInterface;

final readonly class WalletService implements WalletInterface
{
    public function __construct(
        private Database $database,
        private WalletRepository $repository
    ) {
    }

    public static function fromDatabase(Database $database): self
    {
        return new self($database, new WalletRepository($database));
    }

    public function currencies(): array
    {
        return array_map(static fn(array $currency): array => [
            'code' => $currency['code'],
            'name' => $currency['name'],
            'symbol' => $currency['symbol'],
        ], $this->repository->currencies(true));
    }

    public function balance(string $accountId, string $currency): int
    {
        self::assertAccountId($accountId);
        $currency = self::normalizeCurrencyCode($currency);
        if ($this->repository->currency($currency) === false) {
            throw new \InvalidArgumentException('Unknown wallet currency: ' . $currency);
        }
        return $this->repository->balance($accountId, $currency) ?? 0;
    }

    public function credit(string $accountId, string $currency, int $amount, string $source, string $reference, string $reason = ''): string
    {
        self::assertPositiveAmount($amount);
        return (string) $this->change($accountId, $currency, $amount, $source, $reference, $reason, false);
    }

    public function debit(string $accountId, string $currency, int $amount, string $source, string $reference, string $reason = ''): ?string
    {
        self::assertPositiveAmount($amount);
        return $this->change($accountId, $currency, -$amount, $source, $reference, $reason, true);
    }

    public function createCurrency(string $code, string $name, string $symbol = ''): void
    {
        $code = self::normalizeCurrencyCode($code);
        $name = self::normalizeName($name);
        $symbol = self::normalizeSymbol($symbol);
        if ($this->repository->currency($code) !== false) {
            throw new \InvalidArgumentException('Wallet currency already exists: ' . $code);
        }
        $this->repository->createCurrency($code, $name, $symbol === '' ? null : $symbol);
    }

    public function updateCurrency(string $code, string $name, string $symbol, bool $enabled): void
    {
        $code = self::normalizeCurrencyCode($code);
        $name = self::normalizeName($name);
        $symbol = self::normalizeSymbol($symbol);
        if ($this->repository->updateCurrency($code, $name, $symbol === '' ? null : $symbol, $enabled) !== 1) {
            throw new \InvalidArgumentException('Unknown wallet currency: ' . $code);
        }
    }

    public function deleteCurrency(string $code): void
    {
        $code = self::normalizeCurrencyCode($code);
        $this->database->transaction(function () use ($code): void {
            $currency = $this->repository->currency($code, 'update');
            if ($currency === false) {
                throw new \InvalidArgumentException('Unknown wallet currency: ' . $code);
            }
            if (filter_var($currency['enabled'], FILTER_VALIDATE_BOOL)) {
                throw new \InvalidArgumentException('Disable the currency before deleting it.');
            }
            $usage = $this->repository->currencyUsage($code);
            if ($usage['balances'] !== 0 || $usage['ledger'] !== 0) {
                throw new \InvalidArgumentException('A currency with wallet history cannot be deleted.');
            }
            if ($this->repository->deleteCurrency($code) !== 1) {
                throw new \RuntimeException('Wallet currency deletion affected an unexpected number of rows.');
            }
        });
    }

    public function repository(): WalletRepository
    {
        return $this->repository;
    }

    private function change(
        string $accountId,
        string $currency,
        int $signedAmount,
        string $source,
        string $reference,
        string $reason,
        bool $allowInsufficient
    ): ?string {
        self::assertAccountId($accountId);
        $currency = self::normalizeCurrencyCode($currency);
        $source = self::normalizeSource($source);
        $reference = self::normalizeReference($reference);
        $reason = self::normalizeReason($reason);

        $expected = [
            'account_id' => $accountId,
            'currency' => $currency,
            'amount' => $signedAmount,
            'source' => $source,
        ];

        try {
            return $this->database->transaction(function () use ($expected, $accountId, $currency, $signedAmount, $source, $reference, $reason, $allowInsufficient): ?string {
                $existing = $this->repository->ledgerByReference($reference);
                if ($existing !== false) {
                    return $this->assertIdempotentMatch($existing, $expected);
                }
                if (!$this->repository->accountExists($accountId)) {
                    throw new \InvalidArgumentException('Unknown OpenMU account.');
                }
                $currencyRow = $this->repository->currency($currency, 'share');
                if ($currencyRow === false) {
                    throw new \InvalidArgumentException('Unknown wallet currency: ' . $currency);
                }
                if (!filter_var($currencyRow['enabled'], FILTER_VALIDATE_BOOL)) {
                    throw new \LogicException('Wallet currency is disabled: ' . $currency);
                }

                if ($signedAmount > 0) {
                    $this->repository->ensureBalance($accountId, $currency);
                    $balance = $this->repository->balance($accountId, $currency, true);
                    if ($balance === null || $balance < 0) {
                        throw new \RuntimeException('Wallet balance row is missing or invalid after initialization.');
                    }
                    if ($balance > PHP_INT_MAX - $signedAmount) {
                        throw new \OverflowException('Wallet balance would exceed the supported integer range.');
                    }
                    $newBalance = $balance + $signedAmount;
                } else {
                    $balance = $this->repository->balance($accountId, $currency, true);
                    if ($balance === null) {
                        return $allowInsufficient ? null : throw new \RuntimeException('Wallet balance row is missing.');
                    }
                    if ($balance < 0) {
                        throw new \RuntimeException('Wallet balance row is invalid.');
                    }
                    $debit = -$signedAmount;
                    if ($balance < $debit) {
                        return $allowInsufficient ? null : throw new \RuntimeException('Insufficient wallet balance.');
                    }
                    $newBalance = $balance - $debit;
                }

                if ($this->repository->updateBalance($accountId, $currency, $newBalance) !== 1) {
                    throw new \RuntimeException('Wallet balance update affected an unexpected number of rows.');
                }

                return $this->repository->insertLedger(
                    $accountId,
                    $currency,
                    $signedAmount,
                    $newBalance,
                    $reference,
                    $source,
                    $reason
                );
            });
        } catch (\PDOException $throwable) {
            $existing = $this->repository->ledgerByReference($reference);
            if ($existing !== false) {
                return $this->assertIdempotentMatch($existing, $expected);
            }
            throw $throwable;
        }
    }

    private function assertIdempotentMatch(array $existing, array $expected): string
    {
        foreach ($expected as $key => $value) {
            $actual = $key === 'amount' ? (int) ($existing[$key] ?? 0) : (string) ($existing[$key] ?? '');
            if ($actual !== $value) {
                throw new \LogicException('Wallet reference is already used by a different operation.');
            }
        }
        return (string) $existing['id'];
    }

    private static function normalizeCurrencyCode(string $code): string
    {
        $code = trim($code);
        if (preg_match('/^[a-z][a-z0-9_]{0,31}$/', $code) !== 1) {
            throw new \InvalidArgumentException('Invalid wallet currency code.');
        }
        return $code;
    }

    private static function normalizeName(string $name): string
    {
        $name = trim($name);
        $length = self::utf8Length($name, 'Wallet currency name');
        if ($length < 1 || $length > 64) {
            throw new \InvalidArgumentException('Wallet currency name must contain 1 to 64 characters.');
        }
        return $name;
    }

    private static function normalizeSymbol(string $symbol): string
    {
        $symbol = trim($symbol);
        if (self::utf8Length($symbol, 'Wallet currency symbol') > 16) {
            throw new \InvalidArgumentException('Wallet currency symbol cannot exceed 16 characters.');
        }
        return $symbol;
    }

    private static function normalizeSource(string $source): string
    {
        $source = trim($source);
        if (preg_match('/^[a-z][a-z0-9._-]{0,127}$/', $source) !== 1) {
            throw new \InvalidArgumentException('Invalid wallet operation source.');
        }
        return $source;
    }

    private static function normalizeReference(string $reference): string
    {
        $reference = trim($reference);
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{0,190}$/', $reference) !== 1) {
            throw new \InvalidArgumentException('Invalid wallet operation reference.');
        }
        return $reference;
    }

    private static function normalizeReason(string $reason): string
    {
        $reason = trim($reason);
        if (self::utf8Length($reason, 'Wallet operation reason') > 255) {
            throw new \InvalidArgumentException('Wallet operation reason cannot exceed 255 characters.');
        }
        return $reason;
    }

    private static function utf8Length(string $value, string $label): int
    {
        if (preg_match('//u', $value) !== 1) {
            throw new \InvalidArgumentException($label . ' must be valid UTF-8.');
        }
        $count = preg_match_all('/./us', $value);
        if ($count === false) {
            throw new \InvalidArgumentException($label . ' cannot be measured.');
        }
        return $count;
    }

    private static function assertPositiveAmount(int $amount): void
    {
        if ($amount <= 0) {
            throw new \InvalidArgumentException('Wallet amount must be greater than zero.');
        }
    }

    private static function assertAccountId(string $accountId): void
    {
        if (preg_match('/^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[1-5][0-9a-fA-F]{3}-[89abAB][0-9a-fA-F]{3}-[0-9a-fA-F]{12}$/', $accountId) !== 1) {
            throw new \InvalidArgumentException('Invalid OpenMU account id.');
        }
    }
}
