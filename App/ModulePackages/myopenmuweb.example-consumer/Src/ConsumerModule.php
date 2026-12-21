<?php
/**
 * MyOpenMuWeb example
 * SPDX-License-Identifier: GPL-3.0-only
 */
declare(strict_types=1);
namespace MyOpenMuWeb\ExampleConsumer;
use App\Core\Module\{ModuleContext, ModuleInterface, ModuleLifecycleContext};
use App\Core\Event\EventDispatcher;
use App\Core\Http\{Request, Response};
use MyOpenMuWeb\Example\NoticeInterface;
final class ConsumerModule implements ModuleInterface
{
    public function id(): string { return 'myopenmuweb.example-consumer'; }
    public function coreApiVersion(): int { return 3; }
    public function register(ModuleContext $context): void
    {
        $notices = $context->optionalService('myopenmuweb.example','notices', NoticeInterface::class);
        $demo = false; $ext = $context->extensions();
        $ext->listen(EventDispatcher::HTTP_REQUEST, 'request', static function (Request $request) use (&$demo): void { $demo = $request->path()==='/api/example/status'; });
        $ext->listen(EventDispatcher::HTTP_RESPONSE, 'probe', static function (Response $response) use (&$demo, $notices): void {
            if ($demo) $response->setHeader('X-Example-Consumer', $notices instanceof NoticeInterface ? 'available' : 'unavailable');
        });
    }
    public function activate(ModuleLifecycleContext $context): void {}
    public function deactivate(ModuleLifecycleContext $context): void {}
}
