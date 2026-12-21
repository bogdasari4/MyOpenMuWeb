<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Api;

use App\Core\ApplicationContext;
use App\Core\Http\Response;

interface ApiHandler
{
    public function handle(ApplicationContext $app): Response;
}
