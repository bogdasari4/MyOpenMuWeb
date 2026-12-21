<?php

declare(strict_types=1);

namespace App\Core\Action;

use App\Alert;
use App\Core\ApplicationContext;
use App\Core\Http\Response;
use App\Core\Routing\RouteMatch;

final class SelectCharacterAction implements ActionHandler
{
    public function handle(ApplicationContext $app, RouteMatch $route): Response
    {
        $user = $app->session->user();
        if ($user === null) {
            return Response::redirect($app->request->url('/'), 303);
        }

        $name = trim($app->request->postString('character'));
        $selected = $app->session->selectedCharacter();
        if ($name === '' || ($selected !== null && ($selected['name'] ?? null) === $name)) {
            throw new Alert(0x28f, 'info', '/account');
        }

        $character = $app->account->selectCharacter((string) $user['id'], $name);
        if ($character === false) {
            throw new Alert(0x28f, 'info', '/account');
        }

        $app->session->selectCharacter([
            'id' => $character['id'],
            'name' => $character['name'],
        ]);

        return Response::redirect($app->request->url('/account'), 303);
    }
}
