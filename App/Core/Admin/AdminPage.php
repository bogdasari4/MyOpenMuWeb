<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Admin;

use App\Core\Adapter\PageAdapter;
use App\Core\Module\{ModulePackageTrustVerifier, Sha256PackageVerifier};

abstract class AdminPage extends PageAdapter
{
    final protected function requireAdmin(): void
    {
        if (!$this->app->session->isAdminAuthenticated()) {
            $this->redirect($this->app->installation->adminPath());
        }
    }

    final protected function adminData(string $active, array $data = []): array
    {
        $this->requireAdmin();

        return array_merge([
            'basePath' => $this->app->installation->adminPath(),
            'active' => $active,
            'menu' => $this->adminMenu($active),
            'layout' => $this->app->translator->get('admin.layout', []),
        ], $data);
    }

    final protected function adminPath(string $suffix = ''): string
    {
        $base = $this->app->installation->adminPath();
        $suffix = trim($suffix, '/');
        return $suffix === '' ? $base : $base . '/' . $suffix;
    }

    private function adminMenu(string $active): array
    {
        $primary = [];
        foreach ($this->app->menus->items('admin', true) as $id => $item) {
            $primary[$id] = $this->adminMenuItem($id, $item, $active);
        }

        $groups = [];
        foreach ($this->app->menus->groups('admin', true) as $group => $items) {
            if ($group === 'admin') {
                continue;
            }

            $groupId = substr($group, strlen('admin.'));
            foreach ($items as $id => $item) {
                $groups[$groupId][$id] = $this->adminMenuItem($id, $item, $active);
            }
        }

        return ['primary' => $primary, 'groups' => $groups];
    }

    private function adminMenuItem(string $id, array $item, string $active): array
    {
        $link = trim((string) ($item['link'] ?? ''), '/');

        return [
            'id' => $id,
            'name' => (string) (($item['name'] ?? null) ?: $id),
            'link' => $this->adminPath($link),
            'active' => $id === $active || str_starts_with($active, $id . '.'),
        ];
    }

    final protected function uploadedModulePackage(string $field = 'package'): string
    {
        $file = $this->app->request->file($field);
        if ($file === null) {
            throw new \InvalidArgumentException('admin.module.errors.selectPackage');
        }

        $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
        if (!is_int($error) || $error !== UPLOAD_ERR_OK) {
            throw new \InvalidArgumentException($this->uploadErrorMessage(is_int($error) ? $error : UPLOAD_ERR_NO_FILE));
        }

        $temporary = $file['tmp_name'] ?? null;
        if (!is_string($temporary) || $temporary === '' || !is_file($temporary)) {
            throw new \InvalidArgumentException('admin.module.errors.temporaryUnavailable');
        }
        if (PHP_SAPI !== 'cli' && !is_uploaded_file($temporary)) {
            throw new \InvalidArgumentException('admin.module.errors.invalidUploadSource');
        }

        return $temporary;
    }

    final protected function modulePackageTrustVerifier(): ModulePackageTrustVerifier
    {
        return new Sha256PackageVerifier($this->app->request->postString('sha256'));
    }

    final protected function translated(string $path, array $parameters = [], ?string $default = null): string
    {
        return $this->app->translator->format($path, $parameters, $default ?? $path);
    }

    /** @return array{message:string,detail:?string} */
    final protected function localizedOperationError(\Throwable $exception, string $genericKey): array
    {
        $message = $exception->getMessage();
        if (str_starts_with($message, 'admin.')) {
            return ['message' => $this->translated($message), 'detail' => null];
        }

        return [
            'message' => $this->translated($genericKey),
            'detail' => $message === '' ? null : $message,
        ];
    }

    final protected function installationError(\App\Core\Install\InstallationException $exception): string
    {
        return $this->app->translator->format(
            $exception->translationKey(),
            $exception->parameters(),
            (string) $this->app->translator->get('install.errors.operationFailed', 'Installation operation failed.')
        );
    }

    final protected function moduleStateLabel(?string $state): ?string
    {
        if ($state === null || $state === '') {
            return null;
        }
        return $this->translated('admin.moduleStates.' . $state, [], $state);
    }

    final protected function migrationStateLabel(string $state): string
    {
        return $this->translated('admin.migrationStates.' . $state, [], $state);
    }

    private function uploadErrorMessage(int $error): string
    {
        return match ($error) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'admin.module.errors.uploadTooLarge',
            UPLOAD_ERR_PARTIAL => 'admin.module.errors.uploadPartial',
            UPLOAD_ERR_NO_FILE => 'admin.module.errors.selectPackage',
            UPLOAD_ERR_NO_TMP_DIR => 'admin.module.errors.uploadNoTemp',
            UPLOAD_ERR_CANT_WRITE => 'admin.module.errors.uploadWriteFailed',
            UPLOAD_ERR_EXTENSION => 'admin.module.errors.uploadExtension',
            default => 'admin.module.errors.uploadFailed',
        };
    }
}
