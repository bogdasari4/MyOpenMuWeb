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

final class SignUp extends PageAdapter
{
    use Validations;

    public function getInfo(): array
    {
        if ($this->app->session->hasUser()) {
            $this->redirect('/');
        }

        $config = ['validator' => $this->app->config->get('security')['validation']['signup']];
        $data = [
            'text' => $this->text('body.page.signup', []),
            'config' => $config,
        ];
        if (!$this->app->request->isMethod('POST')) {
            return $data;
        }

        $registration = $this->app->request->postArray('signup');
        $registration = $registration === null
            ? null
            : $this->requireStringFields($registration, ['loginName', 'password', 'email']);
        if ($registration === null) {
            throw new Alert(0x2f2, 'warning', '/signup');
        }

        foreach (['loginName', 'password'] as $field) {
            $validator = $config['validator'][$field];
            if (!$this->validateRegularExpression($registration[$field])
                || !$this->validateStringLength($registration[$field], $validator['minLength'], $validator['maxLength'])) {
                throw new Alert(0x2f2, 'warning', '/signup');
            }
        }

        $emailValidator = $config['validator']['email'];
        if (!$this->validateEmail($registration['email'])
            || !$this->validateStringLength($registration['email'], $emailValidator['minLength'], $emailValidator['maxLength'])) {
            throw new Alert(0x2f2, 'warning', '/signup');
        }

        $rate = $this->app->config->get('security')['rateLimit']['signup'];
        $ip = $this->app->request->clientIp();
        $retryAfter = $this->app->rateLimiter->consume('signup', $ip, (int) $rate['limit'], (int) $rate['window']);
        if ($retryAfter > 0) {
            throw new HttpException(429, $this->app->translator->alert(0x429), ['Retry-After' => (string) $retryAfter]);
        }

        if (!$this->app->auth->register($registration['loginName'], $registration['password'], $registration['email'])) {
            throw new Alert(0x32b, 'info', '/signup');
        }

        throw new Alert(0x291, 'success', '/');
    }
}
