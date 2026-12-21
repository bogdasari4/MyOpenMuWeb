<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Template;

use App\Alert;
use App\Core\Adapter\PageAdapter;
use App\Core\ApplicationContext;
use App\Core\Http\Response;
use App\Core\Routing\RouteMatch;
use App\Core\View\BodyViewModel;
use Twig\Environment;
use Twig\Extra\Intl\IntlExtension;
use Twig\TwigFunction;

final class Renderer
{
    private ?Environment $twig = null;

    public function __construct(private readonly ApplicationContext $app)
    {
    }

    public function render(RouteMatch $route): Response
    {
        $definition = $route->route;
        if ($definition->templateName === null || $definition->templateNamespace === null || $definition->pageName === null) {
            throw new \LogicException('Incomplete page route: ' . $definition->name);
        }
        if (!$this->app->templates->exists($definition->templateNamespace, $definition->templateName)) {
            throw new \LogicException('Route template is not registered: ' . $definition->name);
        }

        $data = $this->sharedData();
        if ($definition->standalone) {
            $data['page'][$definition->pageName] = $this->pageInfo($definition->handler, null, $route);
            return Response::html($this->twig()->render($this->templateName($route), $data));
        }

        $body = new BodyViewModel($this->app, $route);
        $pageConfig = $body->pageConfig($definition->pageName);
        $data['page'][$definition->pageName] = $this->pageInfo($definition->handler, $pageConfig, $route);

        if ($definition->subPageHandler !== null && $definition->subPageName !== null) {
            $data['page'][$definition->pageName][$definition->subPageName] = $this->pageInfo(
                $definition->subPageHandler,
                $pageConfig,
                $route
            );
        }

        $content = $this->twig()->render($this->templateName($route), $data);
        return Response::html($this->renderBody($body, $content));
    }

    public function renderAlert(Alert $alert, ?RouteMatch $route = null, int $status = 200): Response
    {
        $body = new BodyViewModel($this->app, $route);
        return Response::html(
            $this->renderBody($body, '', [$alert->view($this->app->translator)]),
            $status
        );
    }

    private function pageInfo(string $handler, ?array $config, RouteMatch $route): array
    {
        $page = new $handler($this->app, $config, $route);
        if (!$page instanceof PageAdapter) {
            throw new \LogicException('Invalid page handler: ' . $handler);
        }

        return $page->getInfo();
    }

    private function templateName(RouteMatch $route): string
    {
        return '@' . $route->route->templateNamespace . '/' . $route->route->templateName;
    }

    private function twig(): Environment
    {
        if ($this->twig !== null) {
            return $this->twig;
        }

        $twig = new Environment(
            $this->app->templates->loader(),
            ['debug' => false, 'charset' => 'UTF-8', 'autoescape' => 'html']
        );
        if (class_exists(\IntlDateFormatter::class)) {
            $twig->addExtension(new IntlExtension());
        }
        $twig->addFunction(new TwigFunction('url', fn(string $path = '/'): string => $this->app->request->url($path)));
        $twig->addFunction(new TwigFunction(
            'asset',
            fn(string $namespace, string $path): string => $this->app->request->url($this->app->assets->url($namespace, $path))
        ));

        return $this->twig = $twig;
    }

    private function sharedData(): array
    {
        return [
            'csrf_token' => $this->app->session->csrfToken(),
            'html_lang' => $this->app->translator->htmlLanguage(),
        ];
    }

    private function renderBody(BodyViewModel $body, string $content, array $alerts = []): string
    {
        $data = array_merge($body->data(), $this->sharedData(), ['content' => $content]);
        if ($alerts !== []) {
            $data['template']['alerts'] = array_merge($data['template']['alerts'], $alerts);
        }

        return $this->twig()->render('Body.html', $data);
    }
}
