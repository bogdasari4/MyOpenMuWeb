<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\View\Block;

use App\Core\ApplicationContext;
use App\Core\Routing\RouteMatch;
use App\Core\View\BlockProvider;

final class SignInFormBlock implements BlockProvider
{
    public function data(ApplicationContext $app, ?RouteMatch $route, array $_config): ?array
    {
        if ($app->session->hasUser() || $route?->route->name === 'sigin') {
            return null;
        }

        return [
            'text' => $app->translator->get('body.block.siginForm', []),
            'config' => $app->config->get('security')['validation']['signin'],
        ];
    }
}
