<?php

declare(strict_types=1);

namespace App\Core\View\Block;

use App\Core\ApplicationContext;
use App\Core\Routing\RouteMatch;
use App\Core\View\BlockProvider;

final class ServerInfoBlock implements BlockProvider
{
    public function data(ApplicationContext $app, ?RouteMatch $route, array $config): array
    {
        return [
            'text' => $app->translator->get('body.block.serverInfo', []),
            'row' => $app->cache->create($config)->get(
                fn(array $_cacheConfig): array => $app->server->sideServerInfo()
            ),
        ];
    }
}
