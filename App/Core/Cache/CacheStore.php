<?php

declare(strict_types=1);

namespace App\Core\Cache;

use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Contracts\Cache\ItemInterface;

final class CacheStore
{
    public function __construct(
        private readonly FilesystemAdapter $adapter,
        private readonly array $config
    ) {
    }

    public function get(callable $callback): mixed
    {
        return $this->adapter->get($this->config['cache']['setName'], function (ItemInterface $item) use ($callback): mixed {
            $item->expiresAfter($this->config['cache']['lifetime']);
            return $callback($this->config);
        });
    }
}
