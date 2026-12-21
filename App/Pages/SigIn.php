<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Pages;

use App\Alert;
use App\Core\Adapter\PageAdapter;
use App\Core\Component\Validations;
use App\Core\Http\HttpException;

final class SigIn extends PageAdapter
{
    use Validations;

    public function getInfo(): array
    {
        if ($this->app->session->hasUser()) {
            $this->redirect('/');
        }

        $config = ['validator' => $this->app->config->get('security')['validation']['signin']];
        $data = [
            'text' => $this->text('body.page.sigin', []),
            'config' => $config,
        ];
        if (!$this->app->request->isMethod('POST')) {
            return $data;
        }

        $credentials = $this->app->request->postArray('sigin');
        $credentials = $credentials === null
            ? null
            : $this->requireStringFields($credentials, ['loginName', 'password']);
        if ($credentials === null) {
            throw new Alert(0x2ee, 'warning', '/sigin');
        }

        foreach (['loginName', 'password'] as $field) {
            $validator = $config['validator'][$field];
            if (!$this->validateRegularExpression($credentials[$field])
                || !$this->validateStringLength($credentials[$field], $validator['minLength'], $validator['maxLength'])) {
                throw new Alert(0x2ee, 'warning', '/sigin');
            }
        }

        $rate = $this->app->config->get('security')['rateLimit']['signin'];
        $ip = $this->app->request->clientIp();
        $retryAfter = $this->app->rateLimiter->consume(
            'signin.ip',
            $ip,
            (int) $rate['ipLimit'],
            (int) $rate['window']
        );
        if ($retryAfter > 0) {
            throw new HttpException(429, $this->app->translator->alert(0x429), ['Retry-After' => (string) $retryAfter]);
        }

        $account = strtolower($credentials['loginName']);
        $retryAfter = $this->app->rateLimiter->consume(
            'signin.account',
            $account,
            (int) $rate['accountLimit'],
            (int) $rate['window']
        );
        if ($retryAfter > 0) {
            throw new HttpException(429, $this->app->translator->alert(0x429), ['Retry-After' => (string) $retryAfter]);
        }

        $user = $this->app->auth->authenticate($credentials['loginName'], $credentials['password']);
        if ($user === false) {
            throw new Alert(0x1ac, 'warning', '/sigin');
        }

        $this->app->rateLimiter->reset('signin.account', $account);
        $this->app->session->setUser($user);
        throw new Alert(0x2f5, 'success', '/account');
    }
}
