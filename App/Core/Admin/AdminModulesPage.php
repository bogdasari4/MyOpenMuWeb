<?php

declare(strict_types=1);

namespace App\Core\Admin;

use App\Core\Module\ModuleManifest;

final class AdminModulesPage extends AdminPage
{
    public function getInfo(): array
    {
        $this->requireAdmin();
        $modules = [];
        foreach ($this->app->moduleRegistry->all() as $id => $record) {
            $manifest = ModuleManifest::fromArray($record['manifest']);
            $technicalError = is_string($record['error'] ?? null) && trim((string) $record['error']) !== ''
                ? (string) $record['error']
                : null;
            $modules[] = [
                'id' => $id,
                'name' => $manifest->name,
                'version' => $manifest->version,
                'coreApi' => $manifest->coreApi,
                'state' => $record['state'],
                'stateLabel' => $this->moduleStateLabel((string) $record['state']),
                'error' => $technicalError === null ? null : $this->translated('admin.modules.registryError'),
                'errorDetail' => $technicalError,
            ];
        }

        $text = $this->app->translator->get('admin.modules', []);
        return $this->adminData('modules', [
            'modules' => $modules,
            'text' => is_array($text) ? $text : [],
        ]);
    }
}
