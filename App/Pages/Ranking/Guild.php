<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Pages\Ranking;

use App\Core\Adapter\PageAdapter;

final class Guild extends PageAdapter
{
    public function getInfo(): array
    {
        $config = $this->pageConfig()['guild'];
        return $this->cache($config)->get(
            fn(array $cacheConfig): array => $this->app->ranking->guilds($cacheConfig)
        );
    }
}
