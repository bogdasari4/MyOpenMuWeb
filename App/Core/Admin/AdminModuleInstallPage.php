<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Admin;

use App\Core\Module\ModulePackageValidator;

final class AdminModuleInstallPage extends AdminPage
{
    public function getInfo(): array
    {
        $this->requireAdmin();

        $error = null;
        $errorDetail = null;
        $installedId = null;
        if ($this->app->request->isMethod('POST')) {
            try {
                $record = $this->app->moduleInstaller->install(
                    $this->uploadedModulePackage(),
                    $this->modulePackageTrustVerifier()
                );
                $installedId = $record['manifest']['id'] ?? null;
                if (!is_string($installedId) || $installedId === '') {
                    throw new \RuntimeException('admin.module.errors.installedIdInvalid');
                }
            } catch (\Throwable $exception) {
                $localized = $this->localizedOperationError($exception, 'admin.moduleInstall.failed');
                $error = $localized['message'];
                $errorDetail = $localized['detail'];
            }

            if ($error === null && $installedId !== null) {
                $this->redirect($this->adminPath('modules/' . rawurlencode($installedId)), 303);
            }
        }

        $text = $this->app->translator->get('admin.moduleInstall', []);
        return $this->adminData('modules', [
            'install' => [
                'error' => $error,
                'errorDetail' => $errorDetail,
                'maxPackageMb' => (int) (ModulePackageValidator::DEFAULT_MAX_ARCHIVE_BYTES / 1024 / 1024),
                'text' => is_array($text) ? $text : [],
            ],
        ]);
    }
}
