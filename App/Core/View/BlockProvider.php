<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\View;

use App\Core\ApplicationContext;
use App\Core\Routing\RouteMatch;

interface BlockProvider
{
    public function data(ApplicationContext $app, ?RouteMatch $route, array $config): mixed;
}
