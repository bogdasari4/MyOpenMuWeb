<?php

declare(strict_types=1);

namespace App\Core\Api;

use App\Core\ApplicationContext;
use App\Core\Http\Response;

interface ApiHandler
{
    public function handle(ApplicationContext $app): Response;
}
