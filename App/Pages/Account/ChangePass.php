<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Pages\Account;

use App\Alert;
use App\Core\Adapter\PageAdapter;
use App\Core\Component\Validations;
use App\Core\Http\HttpException;

final class ChangePass extends PageAdapter
{
    use Validations;

    public function getInfo(): array
    {
        $user = $this->requireUser();
        $config = ['validator' => $this->app->config->get('security')['validation']['changePassword']];
        $data = ['config' => $config];
        if (!$this->app->request->isMethod('POST')) {
            return $data;
        }

        $change = $this->app->request->postArray('changepass');
        $change = $change === null
            ? null
            : $this->requireStringFields($change, ['password', 'newpassword', 'renewpassword']);
        if ($change === null) {
            throw new Alert(0x1af, 'info', '/account/changepass');
        }
        if ($change['password'] === $change['newpassword']) {
            throw new Alert(0x14b, 'info', '/account/changepass');
        }
        if ($change['newpassword'] !== $change['renewpassword']) {
            throw new Alert(0x3b4, 'info', '/account/changepass');
        }

        $validator = $config['validator']['password'];
        if (!$this->validateRegularExpression($change['newpassword'])
            || !$this->validateStringLength($change['newpassword'], $validator['minLength'], $validator['maxLength'])) {
            throw new Alert(0x1af, 'info', '/account/changepass');
        }

        $rate = $this->app->config->get('security')['rateLimit']['changePassword'];
        $accountId = (string) $user['id'];
        $retryAfter = $this->app->rateLimiter->consume(
            'changepass.account',
            $accountId,
            (int) $rate['limit'],
            (int) $rate['window']
        );
        if ($retryAfter > 0) {
            throw new HttpException(429, $this->app->translator->alert(0x429), ['Retry-After' => (string) $retryAfter]);
        }

        if (!$this->app->account->changePassword($accountId, $change['password'], $change['newpassword'])) {
            throw new Alert(0x25a, 'warning', '/account/changepass');
        }

        $this->app->rateLimiter->reset('changepass.account', $accountId);
        if (!$this->app->session->destroy()) {
            throw new \RuntimeException('Unable to close session after password change.');
        }

        throw new Alert(0x2ae, 'success', '/sigin');
    }
}
