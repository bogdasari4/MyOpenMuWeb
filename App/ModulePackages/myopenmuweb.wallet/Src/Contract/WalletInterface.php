<?php

declare(strict_types=1);

namespace MyOpenMuWeb\Wallet\Contract;

interface WalletInterface
{
    /** @return list<array{code:string,name:string,symbol:?string}> */
    public function currencies(): array;

    public function balance(string $accountId, string $currency): int;

    public function credit(
        string $accountId,
        string $currency,
        int $amount,
        string $source,
        string $reference,
        string $reason = ''
    ): string;

    public function debit(
        string $accountId,
        string $currency,
        int $amount,
        string $source,
        string $reference,
        string $reason = ''
    ): ?string;
}
