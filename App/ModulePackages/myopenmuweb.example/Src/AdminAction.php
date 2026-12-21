<?php
/**
 * MyOpenMuWeb example
 * SPDX-License-Identifier: GPL-3.0-only
 */
declare(strict_types=1);
namespace MyOpenMuWeb\Example;
use App\Core\Action\ActionHandler;
use App\Core\ApplicationContext;
use App\Core\Routing\RouteMatch;
use App\Core\Http\{Response, HttpException};
final class AdminAction implements ActionHandler
{
    public function handle(ApplicationContext $app, RouteMatch $route): Response
    {
        if (!$app->session->isAdminAuthenticated()) throw new HttpException(403, 'Forbidden');
        $service = NoticeService::fromDatabase($app->database); $r = $app->request;
        try {
            switch ($r->postString('action')) {
                case 'create': $service->create($r->postString('body')); break;
                case 'update': $service->update($r->postString('id'), $r->postString('body')); break;
                case 'delete': $service->delete($r->postString('id')); break;
                case 'settings':
                    $limit=filter_var($r->postString('limit'), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>100]]);
                    if ($limit===false) throw new \InvalidArgumentException('Invalid limit');
                    $app->configRegistry->save(ExampleModule::ID, ['limit'=>$limit]); break;
                default: throw new \InvalidArgumentException('Unknown action');
            }
        } catch (\InvalidArgumentException $e) { throw new HttpException(400, 'Invalid example input'); }
        return Response::redirect($app->request->url($app->installation->adminPath() . '/example'), 303);
    }
}
