<?php
/**
 * MyOpenMuWeb example
 * SPDX-License-Identifier: GPL-3.0-only
 */
declare(strict_types=1);
namespace MyOpenMuWeb\Example;
use App\Core\Adapter\PageAdapter;
use MyOpenMuWeb\Wallet\Contract\WalletInterface;
final class AccountPage extends PageAdapter
{
    public function getInfo(): array
    {
        $user = $this->requireUser();
        if ($this->route->route->subPageName === ExampleModule::ID . '.character') { $this->requireSelectedCharacter(); }
        $wallet = $this->app->modules->optionalService(ExampleModule::ID, 'myopenmuweb.wallet', 'wallet', WalletInterface::class);
        return ['labels'=>$this->app->translator->get('labels', [], ExampleModule::ID),
            'characters'=>count($this->app->account->characters((string) $user['id'])), 'wallet'=>$wallet!==null];
    }
}
