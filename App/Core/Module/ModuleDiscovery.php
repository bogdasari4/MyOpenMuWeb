<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Module;

final readonly class ModuleDiscovery
{
    public function __construct(private string $modulesRoot)
    {
    }

    /** @return list<DiscoveredModule> */
    public function discover(): array
    {
        if (!is_dir($this->modulesRoot)) {
            return [];
        }

        $candidates = [];
        $iterator = new \FilesystemIterator($this->modulesRoot, \FilesystemIterator::SKIP_DOTS);
        foreach ($iterator as $entry) {
            if (!$entry->isDir()) {
                continue;
            }

            $directory = $entry->getFilename();
            if ($entry->isLink()) {
                $candidates[] = new DiscoveredModule($directory, null, 'Module directory cannot be a symbolic link.');
                continue;
            }

            $manifestFile = $entry->getPathname() . DIRECTORY_SEPARATOR . 'module.json';
            if (!is_file($manifestFile)) {
                $candidates[] = new DiscoveredModule($directory, null, 'module.json is missing.');
                continue;
            }

            try {
                $manifest = ModuleManifest::fromFile($manifestFile);
                if ($manifest->id !== $directory) {
                    throw new \InvalidArgumentException(sprintf(
                        'Manifest id %s does not match module directory %s.',
                        $manifest->id,
                        $directory
                    ));
                }
                $candidates[] = new DiscoveredModule($directory, $manifest);
            } catch (\Throwable $throwable) {
                $candidates[] = new DiscoveredModule($directory, null, $throwable->getMessage());
            }
        }

        usort($candidates, static fn(DiscoveredModule $left, DiscoveredModule $right): int => strcmp($left->directory, $right->directory));
        return $candidates;
    }
}
