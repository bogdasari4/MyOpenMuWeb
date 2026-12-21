<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Action;

use App\Alert;
use App\Core\ApplicationContext;
use App\Core\Http\Response;
use App\Core\Routing\RouteMatch;

final class LogoutAction implements ActionHandler
{
    public function handle(ApplicationContext $app, RouteMatch $route): Response
    {
        if ($app->session->hasUser()) {
            $app->session->destroy();
            throw new Alert(0x287, 'success', '/');
        }

        return Response::redirect($app->request->url('/'), 303);
    }
}
