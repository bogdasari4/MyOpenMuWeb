<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core;

final class Paths
{
    private string $root;

    public function __construct(string $root)
    {
        $resolved = realpath($root);
        $this->root = rtrim(str_replace(['\\', '/'], DIRECTORY_SEPARATOR, $resolved !== false ? $resolved : $root), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    }

    public function root(): string
    {
        return $this->root;
    }

    public function app(): string
    {
        return $this->root . 'App' . DIRECTORY_SEPARATOR;
    }

    public function storage(): string
    {
        return $this->root . 'Storage' . DIRECTORY_SEPARATOR;
    }

    public function cache(): string
    {
        return $this->storage() . 'Cache' . DIRECTORY_SEPARATOR;
    }

    public function rateLimit(): string
    {
        return $this->storage() . 'RateLimit' . DIRECTORY_SEPARATOR;
    }

    public function scheduler(): string
    {
        return $this->storage() . 'Scheduler' . DIRECTORY_SEPARATOR;
    }

    public function schedulerStateFile(): string
    {
        return $this->scheduler() . 'state.json';
    }

    public function schedulerLockFile(): string
    {
        return $this->scheduler() . 'scheduler.lock';
    }

    public function schedulerEntry(): string
    {
        return $this->app() . 'Console' . DIRECTORY_SEPARATOR . 'scheduler.php';
    }

    public function modules(): string
    {
        return $this->root . 'Modules' . DIRECTORY_SEPARATOR;
    }

    public function moduleData(): string
    {
        return $this->storage() . 'Modules' . DIRECTORY_SEPARATOR;
    }

    public function moduleRegistryFile(): string
    {
        return $this->moduleData() . 'registry.json';
    }

    public function moduleOperationLockFile(): string
    {
        return $this->moduleData() . 'operations.lock';
    }

    public function config(): string
    {
        return $this->app() . 'Config' . DIRECTORY_SEPARATOR;
    }

    public function languages(): string
    {
        return $this->app() . 'Language' . DIRECTORY_SEPARATOR;
    }

    public function templates(): string
    {
        return $this->root . 'Templates' . DIRECTORY_SEPARATOR;
    }

    public function systemTemplates(): string
    {
        return $this->app() . 'Core' . DIRECTORY_SEPARATOR . 'Template' . DIRECTORY_SEPARATOR . 'System' . DIRECTORY_SEPARATOR;
    }

    public function systemAssets(): string
    {
        return $this->app() . 'Core' . DIRECTORY_SEPARATOR . 'Asset' . DIRECTORY_SEPARATOR . 'System' . DIRECTORY_SEPARATOR;
    }

    public function activeTemplate(string $template): string
    {
        return $this->templates() . trim($template, '/\\') . DIRECTORY_SEPARATOR;
    }

    public function activeTemplatePages(string $template): string
    {
        return $this->activeTemplate($template) . 'Pages' . DIRECTORY_SEPARATOR;
    }

    public function configFile(string $name): string
    {
        return $this->config() . $name . '.json';
    }

    public function runtimeFile(): string
    {
        return $this->storage() . 'runtime.json';
    }

    public function languageFile(int $code, string $name): string
    {
        return $this->languages() . $code . DIRECTORY_SEPARATOR . $name . '.json';
    }
}
