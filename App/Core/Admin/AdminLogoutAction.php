<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Admin;

use App\Core\Action\ActionHandler;
use App\Core\ApplicationContext;
use App\Core\Http\Response;
use App\Core\Routing\RouteMatch;

final class AdminLogoutAction implements ActionHandler
{
    public function handle(ApplicationContext $app, RouteMatch $route): Response
    {
        $adminPath = $app->installation->adminPath();
        if ($app->session->isAdminAuthenticated()) {
            $app->session->deauthenticateAdmin();
        }

        return Response::redirect($app->request->url($adminPath), 303);
    }
}
