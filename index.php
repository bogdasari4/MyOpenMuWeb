<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

if (PHP_VERSION_ID < 80200) {
    http_response_code(500);
    header('Content-Type: text/html; charset=UTF-8');
    header('Cache-Control: no-store');
    echo '<!doctype html><html lang="ru"><meta charset="utf-8"><title>MyOpenMuWeb</title><body style="font-family:system-ui;margin:3rem"><h1>MyOpenMuWeb</h1><p>Для запуска установщика требуется PHP 8.2 или новее.</p><p>Текущая версия: ' . htmlspecialchars(PHP_VERSION, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p></body></html>';
    exit;
}

require __DIR__ . '/App/Package/autoload.php';

(new App\Core\Kernel(__DIR__))->run();
