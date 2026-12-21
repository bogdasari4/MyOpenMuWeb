<?php

declare(strict_types=1);

namespace App\Pages\Ranking;

use App\Core\Adapter\PageAdapter;

final class Character extends PageAdapter
{
    public function getInfo(): array
    {
        $config = $this->pageConfig()['character'];
        return $this->cache($config)->get(
            fn(array $cacheConfig): array => $this->app->ranking->characters($cacheConfig)
        );
    }
}
