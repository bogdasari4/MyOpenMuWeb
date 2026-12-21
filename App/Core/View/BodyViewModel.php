<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\View;

use App\Alert;
use App\Core\ApplicationContext;
use App\Core\Cache\CoreCacheProfiles;
use App\Core\Routing\RouteMatch;

final class BodyViewModel
{
    private readonly array $pagesConfig;
    private readonly array $blocksConfig;
    private readonly array $cachePolicy;

    public function __construct(
        private readonly ApplicationContext $app,
        private readonly ?RouteMatch $route = null
    ) {
        $this->pagesConfig = $this->app->config->get('pages');
        $this->blocksConfig = $this->app->config->get('blocks');
        $this->cachePolicy = $this->app->config->get('cache');
    }

    public function data(): array
    {
        $authenticated = $this->app->session->hasUser();
        $alerts = [];
        foreach ($this->app->session->consumeFlashes() as $flash) {
            $alerts[] = (new Alert($flash['code'], $flash['type']))->view($this->app->translator);
        }

        $blocks = [];
        foreach ($this->blocksConfig as $name => $config) {
            if (!is_array($config)) {
                continue;
            }
            $runtime = array_replace_recursive($config, CoreCacheProfiles::block((string) $name, $this->cachePolicy));
            $blocks[$name] = !empty($runtime['enabled'])
                ? $this->app->blocks->data((string) $name, $this->app, $this->route, $runtime)
                : null;
        }

        return [
            'template' => [
                'body' => [
                    'header' => [
                        'isLogin' => $authenticated,
                        'nav' => $this->app->menus->items('header', $authenticated),
                    ],
                    'main' => ['block' => $blocks],
                ],
                'text' => $this->app->translator->get('body.template', []),
                'languages' => $this->app->translator->languages(),
                'currentLanguage' => $this->app->translator->languageCode(),
                'alerts' => $alerts,
            ],
        ];
    }

    public function pageConfig(string $pageName): array
    {
        $page = $this->pagesConfig[$pageName] ?? [];
        $profile = CoreCacheProfiles::page($pageName, $this->cachePolicy);

        return array_replace_recursive(
            is_array($page) ? $page : [],
            $profile
        );
    }
}
