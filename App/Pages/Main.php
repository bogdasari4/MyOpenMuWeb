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

final class Main extends PageAdapter
{
    public function getInfo(): array
    {
        $items = $this->cache()->get(function (array $config): array {
            return $this->app->news->latest(is_array($config['news'] ?? null) ? $config['news'] : []);
        });

        foreach ($items as &$item) {
            $timestamp = $item['publishedAt'] ?? null;
            $item['date'] = is_int($timestamp) ? $this->formatDate($timestamp) : '';
        }
        unset($item);

        return [
            'text' => $this->text('body.page.main', []),
            'items' => $items,
        ];
    }

    private function formatDate(int $timestamp): string
    {
        $system = $this->app->config->get('system');
        $timezone = (string) ($system['timezone'] ?? 'UTC');
        if (!class_exists(\IntlDateFormatter::class)) {
            return (new \DateTimeImmutable('@' . $timestamp))->setTimezone(new \DateTimeZone($timezone))->format('Y-m-d');
        }

        $formatter = new \IntlDateFormatter(
            $this->app->translator->htmlLanguage(),
            \IntlDateFormatter::MEDIUM,
            \IntlDateFormatter::NONE,
            $timezone
        );
        $formatted = $formatter->format($timestamp);
        return is_string($formatted) ? $formatted : '';
    }
}
