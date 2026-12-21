<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Translation;

use App\Core\Paths;

final class LanguageCatalog
{
    /** @var list<array{code:int,name:string,html:string}>|null */
    private ?array $languages = null;

    public function __construct(private readonly Paths $paths)
    {
    }

    /** @return list<array{code:int,name:string,html:string}> */
    public function all(): array
    {
        if ($this->languages !== null) {
            return $this->languages;
        }

        $languages = [];
        $entries = is_dir($this->paths->languages()) ? scandir($this->paths->languages()) : false;
        if (!is_array($entries)) {
            return $this->languages = [];
        }

        foreach ($entries as $entry) {
            if (!ctype_digit($entry)) {
                continue;
            }

            $file = $this->paths->languageFile((int) $entry, 'Main');
            if (!is_file($file)) {
                continue;
            }

            try {
                $decoded = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                continue;
            }
            if (!is_array($decoded)) {
                continue;
            }

            $name = trim((string) ($decoded['localization'] ?? ''));
            $html = strtolower(trim((string) ($decoded['html'] ?? '')));
            if ($name === '' || preg_match('/^[a-z]{2,3}(?:-[a-z0-9]{2,8})*$/', $html) !== 1) {
                continue;
            }

            $languages[] = ['code' => (int) $entry, 'name' => $name, 'html' => $html];
        }

        usort($languages, static fn(array $left, array $right): int => strcasecmp($left['name'], $right['name']));
        return $this->languages = $languages;
    }

    public function has(int $code): bool
    {
        foreach ($this->all() as $language) {
            if ($language['code'] === $code) {
                return true;
            }
        }
        return false;
    }
}
