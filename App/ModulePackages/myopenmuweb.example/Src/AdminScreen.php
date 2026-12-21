<?php
/**
 * MyOpenMuWeb example
 * SPDX-License-Identifier: GPL-3.0-only
 */
declare(strict_types=1);
namespace MyOpenMuWeb\Example;
use App\Core\Admin\AdminPage;
final class AdminScreen extends AdminPage
{
    public function getInfo(): array
    {
        $this->requireAdmin();
        return $this->adminData(ExampleModule::ID, ['example'=>[
            'labels'=>$this->app->translator->get('labels', [], ExampleModule::ID),
            'items'=>NoticeService::fromDatabase($this->app->database)->latest(100),
            'settings'=>$this->app->configRegistry->get(ExampleModule::ID), 'save'=>$this->adminPath('example/save')]]);
    }
}
