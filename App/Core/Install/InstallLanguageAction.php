<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Install;

use App\Core\Action\ActionHandler;
use App\Core\ApplicationContext;
use App\Core\Http\Response;
use App\Core\Routing\RouteMatch;

final class InstallLanguageAction implements ActionHandler
{
    public function handle(ApplicationContext $app, RouteMatch $route): Response
    {
        $code = $app->translator->normalizeLanguageCode($app->request->postString('language'));

        return Response::redirect($app->request->url('/install/requirements'), 303)
            ->withCookie(
                'LanguageCode',
                (string) $code,
                time() + $app->translator->cookieLifetime(),
                $app->request->cookiePath(),
                $app->request->cookiesMustBeSecure()
            );
    }
}
