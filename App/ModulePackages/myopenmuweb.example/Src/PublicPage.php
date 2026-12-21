<?php
/**
 * MyOpenMuWeb example
 * SPDX-License-Identifier: GPL-3.0-only
 */
declare(strict_types=1);
namespace MyOpenMuWeb\Example;
use App\Core\Adapter\PageAdapter;
final class PublicPage extends PageAdapter
{
    public function getInfo(): array
    {
        $settings = $this->app->configRegistry->get(ExampleModule::ID);
        return ['labels'=>$this->app->translator->get('labels', [], ExampleModule::ID),
            'items'=>NoticeService::fromDatabase($this->app->database)->latest($settings['limit']),
            'summary'=>$this->app->blocks->data(ExampleModule::ID . '.summary', $this->app, $this->route, [])];
    }
}
