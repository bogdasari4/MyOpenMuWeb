<?php
/**
 * MyOpenMuWeb example
 * SPDX-License-Identifier: GPL-3.0-only
 */
declare(strict_types=1);
namespace MyOpenMuWeb\Example;
use App\Core\Api\ApiHandler;
use App\Core\ApplicationContext;
use App\Core\Http\Response;
final class StatusApi implements ApiHandler
{
    public function handle(ApplicationContext $app): Response
    { return new Response(json_encode(['count'=>NoticeService::fromDatabase($app->database)->count()], JSON_THROW_ON_ERROR), 200,
        ['Content-Type'=>'application/json; charset=UTF-8','Cache-Control'=>'no-store']); }
}
