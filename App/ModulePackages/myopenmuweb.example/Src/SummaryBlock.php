<?php
/**
 * MyOpenMuWeb example
 * SPDX-License-Identifier: GPL-3.0-only
 */
declare(strict_types=1);
namespace MyOpenMuWeb\Example;
use App\Core\ApplicationContext;
use App\Core\Routing\RouteMatch;
use App\Core\View\BlockProvider;
final readonly class SummaryBlock implements BlockProvider
{
    public function __construct(private NoticeInterface $notices) {}
    public static function cacheConfig(): array { return ['cache'=>['setName'=>'example.notice.count','subdir'=>'ExampleNotice','lifetime'=>30]]; }
    public function data(ApplicationContext $app, ?RouteMatch $route, array $config): array
    { return ['count'=>$app->cache->create(self::cacheConfig())->get(fn(array $cfg): int => $this->notices->count())]; }
}
