<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Admin;

use App\Core\Adapter\PageAdapter;
use App\Core\Http\HttpException;

final class AdminAccessPage extends PageAdapter
{
    public function getInfo(): array
    {
        $text = $this->app->translator->get('admin.accessLogin', []);
        $text = is_array($text) ? $text : [];

        if ($this->app->request->isMethod('POST')) {
            $rate = $this->app->config->get('security')['rateLimit']['admin'];
            $identity = $this->app->request->clientIp();
            $retryAfter = $this->app->rateLimiter->consume(
                'admin.token.ip',
                $identity,
                (int) $rate['limit'],
                (int) $rate['window']
            );
            if ($retryAfter > 0) {
                throw new HttpException(
                    429,
                    (string) ($text['tooManyAttempts'] ?? 'Too many sign-in attempts.'),
                    ['Retry-After' => (string) $retryAfter]
                );
            }

            if (!$this->app->installation->verifyAdminToken($this->app->request->postString('token'))) {
                return [
                    'authenticated' => false,
                    'error' => (string) ($text['invalidToken'] ?? 'Invalid administrator token.'),
                    'text' => $text,
                ];
            }

            $this->app->rateLimiter->reset('admin.token.ip', $identity);
            $this->app->session->authenticateAdmin();
            $this->redirect($this->app->installation->adminPath() . '/dashboard');
        }

        if ($this->app->session->isAdminAuthenticated()) {
            $this->redirect($this->app->installation->adminPath() . '/dashboard');
        }

        return ['authenticated' => false, 'text' => $text];
    }
}
