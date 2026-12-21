#!/usr/bin/env php
<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

use App\Core\Http\Request;
use App\Core\Kernel;

$root = dirname(__DIR__, 2);
require $root . '/App/Package/autoload.php';

try {
    $context = (new Kernel($root, new Request('CLI', '/')))->boot();
    if (!$context->installation->isInstalled()) {
        fwrite(STDERR, "MyOpenMuWeb is not installed.\n");
        exit(2);
    }

    $system = $context->config->get('system');
    if (($system['scheduler']['mode'] ?? null) !== 'cron') {
        exit(0);
    }

    $result = $context->scheduler->runDue('cron');
    if ($result['error'] !== null) {
        fwrite(STDERR, $result['error'] . PHP_EOL);
        exit(1);
    }

    exit(0);
} catch (Throwable $throwable) {
    fwrite(STDERR, $throwable->getMessage() . PHP_EOL);
    exit(1);
}
