<?php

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
