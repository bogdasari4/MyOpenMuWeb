<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Pages;

use App\Core\Adapter\PageAdapter;
use App\Core\Http\ExternalUrl;

final class Downloads extends PageAdapter
{
    public function getInfo(): array
    {
        $currentLanguage = $this->app->translator->languageCode();
        $defaultLanguage = $this->app->translator->defaultLanguageCode();
        $groups = [];

        foreach ($this->pageConfig()['groups'] ?? [] as $group) {
            if (!is_array($group) || empty($group['enabled'])) {
                continue;
            }

            $title = $this->localized($group['title'] ?? [], $currentLanguage, $defaultLanguage);
            if ($title === '') {
                continue;
            }

            $items = [];
            foreach (is_array($group['items'] ?? null) ? $group['items'] : [] as $item) {
                if (!is_array($item) || empty($item['enabled'])) {
                    continue;
                }

                $name = $this->localized($item['name'] ?? [], $currentLanguage, $defaultLanguage);
                if ($name === '') {
                    continue;
                }

                $links = [];
                foreach (is_array($item['links'] ?? null) ? $item['links'] : [] as $link) {
                    if (!is_array($link)) {
                        continue;
                    }
                    $mirrorName = trim((string) ($link['name'] ?? ''));
                    $url = ExternalUrl::http((string) ($link['url'] ?? ''));
                    if ($mirrorName === '' || $url === null) {
                        continue;
                    }
                    $links[] = ['name' => $mirrorName, 'url' => $url];
                }
                if ($links === []) {
                    continue;
                }

                $updatedAt = trim((string) ($item['updatedAt'] ?? ''));
                $items[] = [
                    'name' => $name,
                    'description' => $this->localized($item['description'] ?? [], $currentLanguage, $defaultLanguage),
                    'version' => trim((string) ($item['version'] ?? '')),
                    'size' => trim((string) ($item['size'] ?? '')),
                    'updatedAt' => $updatedAt,
                    'updatedLabel' => $this->formatDate($updatedAt),
                    'sha256' => strtolower(trim((string) ($item['sha256'] ?? ''))),
                    'links' => $links,
                ];
            }

            if ($items === []) {
                continue;
            }

            $groups[] = [
                'title' => $title,
                'items' => $items,
            ];
        }

        return [
            'text' => $this->text('body.page.downloads', []),
            'groups' => $groups,
        ];
    }

    private function localized(mixed $value, int $currentLanguage, int $defaultLanguage): string
    {
        if (!is_array($value)) {
            return '';
        }

        foreach ([$currentLanguage, $defaultLanguage] as $code) {
            $text = trim((string) ($value[$code] ?? $value[(string) $code] ?? ''));
            if ($text !== '') {
                return $text;
            }
        }

        foreach ($value as $text) {
            $text = trim((string) $text);
            if ($text !== '') {
                return $text;
            }
        }

        return '';
    }

    private function formatDate(string $value): string
    {
        if ($value === '') {
            return '';
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone('UTC'));
        if ($date === false || $date->format('Y-m-d') !== $value) {
            return '';
        }

        if (!class_exists(\IntlDateFormatter::class)) {
            return $value;
        }

        $formatter = new \IntlDateFormatter(
            $this->app->translator->htmlLanguage(),
            \IntlDateFormatter::MEDIUM,
            \IntlDateFormatter::NONE,
            'UTC'
        );
        $formatted = $formatter->format($date);
        return is_string($formatted) ? $formatted : $value;
    }
}
