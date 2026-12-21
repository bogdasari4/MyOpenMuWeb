<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Install;

use App\Core\Adapter\PageAdapter;

final class InstallPage extends PageAdapter
{
    public function getInfo(): array
    {
        $data = match ($this->route->route->name) {
            'install.language' => $this->language(),
            'install.requirements' => $this->requirements(),
            'install.database' => $this->database(),
            'install.server-api' => $this->serverApi(),
            'install.complete' => $this->complete(),
            default => throw new \LogicException('Unknown installer route.'),
        };

        $text = $this->app->translator->get('install', []);
        $data['text'] = is_array($text) ? $text : [];
        $data['languageCode'] = $this->app->translator->languageCode();
        return $data;
    }

    private function language(): array
    {
        return [
            'step' => 'language',
            'languages' => $this->app->translator->languages(),
        ];
    }

    private function requirements(): array
    {
        $requirements = $this->localizedRequirements();
        if (!$this->app->request->isMethod('POST')) {
            return ['step' => 'requirements', 'requirements' => $requirements, 'canContinue' => false];
        }

        $action = $this->app->request->postString('action');
        if ($action === 'continue') {
            if (!$this->app->installation->requirementsSatisfied($this->app->request)) {
                return [
                    'step' => 'requirements',
                    'requirements' => $requirements,
                    'canContinue' => false,
                    'error' => $this->translated('install.messages.requirementsFix'),
                ];
            }
            $this->redirect('/install/database');
        }

        if ($action !== 'test') {
            return [
                'step' => 'requirements',
                'requirements' => $requirements,
                'canContinue' => false,
                'error' => $this->translated('install.errors.invalidAction'),
            ];
        }

        $satisfied = !in_array(false, array_column($requirements, 'passed'), true);
        return [
            'step' => 'requirements',
            'requirements' => $requirements,
            'canContinue' => $satisfied,
            $satisfied ? 'success' : 'error' => $satisfied
                ? $this->translated('install.messages.requirementsPassed')
                : $this->translated('install.messages.requirementsFix'),
        ];
    }

    private function database(): array
    {
        if (!$this->app->installation->requirementsSatisfied($this->app->request)) {
            $this->app->session->clearInstallationDraft();
            $this->redirect('/install/requirements');
        }

        $database = $this->app->session->installationDatabase();
        if (!$this->app->request->isMethod('POST')) {
            if ($database !== null) {
                return [
                    'step' => 'database',
                    'verified' => true,
                    'values' => $this->databaseValues($database),
                    'success' => $this->translated('install.messages.databaseVerified'),
                ];
            }

            return ['step' => 'database', 'verified' => false, 'values' => $this->databaseValues(null)];
        }

        $action = $this->app->request->postString('action');
        if ($action === 'edit') {
            $this->app->session->clearInstallationDraft();
            $this->redirect('/install/database', 303);
        }

        if ($action === 'continue') {
            if ($database === null) {
                return [
                    'step' => 'database',
                    'verified' => false,
                    'values' => $this->databaseValues(null),
                    'error' => $this->translated('install.messages.databaseTestFirst'),
                ];
            }
            $this->redirect('/install/server-api');
        }

        $values = [
            'host' => trim($this->app->request->postString('host')),
            'port' => trim($this->app->request->postString('port', '5432')),
            'dbname' => trim($this->app->request->postString('dbname')),
            'user' => trim($this->app->request->postString('user')),
        ];
        if ($action !== 'test') {
            return ['step' => 'database', 'verified' => false, 'values' => $values, 'error' => $this->translated('install.errors.invalidAction')];
        }

        $this->app->session->clearInstallationDraft();
        try {
            $database = $this->app->installation->testDatabase([
                ...$values,
                'password' => $this->app->request->postString('password'),
            ]);
        } catch (InstallationException $exception) {
            return ['step' => 'database', 'verified' => false, 'values' => $values, 'error' => $this->installationError($exception)];
        } catch (\InvalidArgumentException $exception) {
            return ['step' => 'database', 'verified' => false, 'values' => $values, 'error' => $this->translated($exception->getMessage(), [], 'install.errors.invalidDatabase')];
        }

        $this->app->session->setInstallationDatabase($database);
        $this->redirect('/install/database', 303);
    }

    private function serverApi(): array
    {
        if (!$this->app->installation->requirementsSatisfied($this->app->request)) {
            $this->app->session->clearInstallationDraft();
            $this->redirect('/install/requirements');
        }

        $database = $this->app->session->installationDatabase();
        if ($database === null) {
            $this->app->session->clearInstallationServerApi();
            $this->redirect('/install/database');
        }

        $server = $this->app->session->installationServerApi();
        if (!$this->app->request->isMethod('POST')) {
            if ($server !== null) {
                return [
                    'step' => 'server-api',
                    'verified' => true,
                    'values' => $this->serverApiValues($server),
                    'success' => $this->translated('install.messages.apiVerified'),
                ];
            }

            return ['step' => 'server-api', 'verified' => false, 'values' => $this->serverApiValues(null)];
        }

        $action = $this->app->request->postString('action');
        if ($action === 'edit') {
            $this->app->session->clearInstallationServerApi();
            $this->redirect('/install/server-api', 303);
        }

        if ($action === 'install') {
            if ($server === null) {
                return [
                    'step' => 'server-api',
                    'verified' => false,
                    'values' => $this->serverApiValues(null),
                    'error' => $this->translated('install.messages.apiTestFirst'),
                ];
            }

            try {
                $result = $this->app->installation->install($database, $server);
            } catch (InstallationException $exception) {
                return [
                    'step' => 'server-api',
                    'verified' => true,
                    'values' => $this->serverApiValues($server),
                    'error' => $this->installationError($exception),
                ];
            } catch (\InvalidArgumentException|\PDOException|\RuntimeException|\LogicException) {
                return [
                    'step' => 'server-api',
                    'verified' => true,
                    'values' => $this->serverApiValues($server),
                    'error' => $this->translated('install.messages.finalCheckFailed'),
                ];
            }

            $this->app->session->clearInstallationDraft();
            $this->app->session->setInstallationResult($result['adminPath'], $result['token']);
            $this->redirect('/install/complete');
        }

        $values = [
            'baseUrl' => trim($this->app->request->postString('baseUrl')),
            'gameServerHost' => trim($this->app->request->postString('gameServerHost')),
        ];
        if ($action !== 'test') {
            return ['step' => 'server-api', 'verified' => false, 'values' => $values, 'error' => $this->translated('install.errors.invalidAction')];
        }

        $this->app->session->clearInstallationServerApi();
        $input = [
            ...$values,
            'apiKey' => $this->app->request->postString('apiKey'),
        ];

        try {
            $tested = $this->app->installation->testServerApi($input);
        } catch (InstallationException $exception) {
            return ['step' => 'server-api', 'verified' => false, 'values' => $values, 'error' => $this->installationError($exception)];
        } catch (\InvalidArgumentException $exception) {
            return ['step' => 'server-api', 'verified' => false, 'values' => $values, 'error' => $this->translated($exception->getMessage(), [], 'install.errors.invalidApi')];
        }

        $this->app->session->setInstallationServerApi([
            'baseUrl' => $tested['adminApi']['baseUrl'],
            'apiKey' => $tested['adminApi']['apiKey'],
            'gameServerHost' => $tested['gameServerProbe']['host'],
        ]);
        $this->redirect('/install/server-api', 303);
    }

    private function complete(): array
    {
        $result = $this->app->session->consumeInstallationResult();
        if ($result === null) {
            $this->redirect('/install');
        }

        return ['step' => 'complete', 'adminPath' => $result['adminPath'], 'token' => $result['token']];
    }

    /** @return list<array{key:string,label:string,passed:bool,detail:string}> */
    private function localizedRequirements(): array
    {
        $localized = [];
        foreach ($this->app->installation->requirements($this->app->request) as $requirement) {
            $localized[] = [
                'key' => $requirement['key'],
                'label' => $this->translated($requirement['labelKey'], $requirement['labelParams']),
                'passed' => $requirement['passed'],
                'detail' => $this->translated($requirement['detailKey'], $requirement['detailParams']),
            ];
        }
        return $localized;
    }

    private function installationError(InstallationException $exception): string
    {
        return $this->translated($exception->translationKey(), $exception->parameters(), 'install.errors.operationFailed');
    }

    /** @param array<string,scalar|null> $parameters */
    private function translated(string $key, array $parameters = [], ?string $fallbackKey = null): string
    {
        $default = $fallbackKey === null ? $key : (string) $this->app->translator->get($fallbackKey, $fallbackKey);
        return $this->app->translator->format($key, $parameters, $default);
    }

    /** @return array{host:string,port:int|string,dbname:string,user:string} */
    private function databaseValues(?array $database): array
    {
        return [
            'host' => (string) ($database['host'] ?? ''),
            'port' => $database['port'] ?? '5432',
            'dbname' => (string) ($database['dbname'] ?? 'openmu'),
            'user' => (string) ($database['user'] ?? ''),
        ];
    }

    /** @return array{baseUrl:string,gameServerHost:string} */
    private function serverApiValues(?array $server): array
    {
        return [
            'baseUrl' => (string) ($server['baseUrl'] ?? ''),
            'gameServerHost' => (string) ($server['gameServerHost'] ?? ''),
        ];
    }
}
