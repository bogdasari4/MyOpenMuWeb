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

final class RankingInfoBlock implements BlockProvider
{
    public function data(ApplicationContext $app, ?RouteMatch $route, array $config): array
    {
        $rows = $app->cache->create($config)->get(
            fn(array $cacheConfig): array => $app->ranking->characters($cacheConfig)
        );

        return [
            'text' => $app->translator->get('body.block.rankingInfo', []),
            'row' => array_slice($rows, 0, max(0, (int) ($config['rows'] ?? 0))),
        ];
    }
}
