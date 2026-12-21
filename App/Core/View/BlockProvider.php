<?php

declare(strict_types=1);

namespace App\Core\View;

use App\Core\ApplicationContext;
use App\Core\Routing\RouteMatch;

interface BlockProvider
{
    public function data(ApplicationContext $app, ?RouteMatch $route, array $config): mixed;
}
