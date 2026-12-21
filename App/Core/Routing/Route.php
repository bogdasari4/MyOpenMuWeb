<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Routing;

final readonly class Route
{
    public const PAGE = 'page';
    public const ACTION = 'action';

    /** @param list<string> $methods */
    public function __construct(
        public string $name,
        public array $methods,
        public string $pattern,
        public string $type,
        public string $handler,
        public ?string $pageName = null,
        public ?string $subPageName = null,
        public ?string $subPageHandler = null,
        public ?string $templateName = null,
        public ?string $templateNamespace = null,
        public bool $standalone = false
    ) {
        if (!in_array($type, [self::PAGE, self::ACTION], true)) {
            throw new \InvalidArgumentException('Unsupported route type: ' . $type);
        }
        if ($methods === []) {
            throw new \InvalidArgumentException('Web route must declare at least one method.');
        }
        foreach ($methods as $method) {
            if (!is_string($method) || !in_array(strtoupper($method), ['GET', 'HEAD', 'POST'], true)) {
                throw new \InvalidArgumentException('Web routes support only GET, HEAD and POST.');
            }
        }
        if ($type === self::ACTION && (count($methods) !== 1 || strtoupper($methods[0]) !== 'POST')) {
            throw new \InvalidArgumentException('Web action routes must be POST-only.');
        }
        if ($standalone && $type !== self::PAGE) {
            throw new \InvalidArgumentException('Only page routes can use standalone rendering.');
        }
    }

    public function allows(string $method): bool
    {
        return in_array(strtoupper($method), array_map('strtoupper', $this->methods), true);
    }
}
