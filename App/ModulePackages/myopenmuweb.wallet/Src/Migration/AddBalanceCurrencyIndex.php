<?php

declare(strict_types=1);

namespace MyOpenMuWeb\Wallet\Migration;

use App\Core\Module\{ModuleLifecycleContext, ModuleMigrationInterface};

final class AddBalanceCurrencyIndex implements ModuleMigrationInterface
{
    public function up(ModuleLifecycleContext $context): void
    {
        $context->database()->execute(
            'CREATE INDEX "WalletBalanceCurrencyIdx" ON '
            . $context->table('Balance') . ' ("CurrencyCode")'
        );
    }
}
