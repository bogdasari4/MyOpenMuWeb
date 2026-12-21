<?php

declare(strict_types=1);

namespace App\Core\Action;

use App\Core\ApplicationContext;
use App\Core\Http\Response;
use App\Core\Routing\RouteMatch;

interface ActionHandler
{
    public function handle(ApplicationContext $app, RouteMatch $route): Response;
}
