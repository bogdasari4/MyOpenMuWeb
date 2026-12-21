<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace MyOpenMuWeb\Wallet\Admin;

use App\Core\Admin\AdminPage;
use App\Core\Http\HttpException;
use MyOpenMuWeb\Wallet\{WalletRepository, WalletService};

final class WalletAdminPage extends AdminPage
{
    private const SECTIONS = ['currencies', 'balances', 'history'];

    public function getInfo(): array
    {
        $this->requireAdmin();
        if ($this->route->route->name === 'myopenmuweb.wallet.admin.default') {
            $this->redirect($this->adminPath('wallet/currencies'));
        }

        $section = (string) $this->parameter('section', '');
        if (!in_array($section, self::SECTIONS, true)) {
            throw new HttpException(404, 'Not found.');
        }

        $service = WalletService::fromDatabase($this->app->database);
        $error = null;
        if ($this->app->request->isMethod('POST')) {
            try {
                $redirectQuery = $this->save($section, $service);
                $this->redirect($this->adminPath('wallet/' . $section) . $redirectQuery, 303);
            } catch (\InvalidArgumentException|\LogicException|\RuntimeException $exception) {
                $error = $exception->getMessage();
            }
        }

        return $this->adminData('myopenmuweb.wallet.' . $section, [
            'wallet' => [
                'section' => $section,
                'error' => $error,
                'labels' => $this->labels(),
                'data' => $this->data($section, $service),
            ],
        ]);
    }

    private function save(string $section, WalletService $service): string
    {
        $action = $this->app->request->postString('action');
        if ($section === 'currencies') {
            if ($action === 'create') {
                $code = trim($this->app->request->postString('code'));
                $service->createCurrency(
                    $code,
                    $this->app->request->postString('name'),
                    $this->app->request->postString('symbol')
                );
                return '?edit=' . rawurlencode($code);
            }
            if ($action === 'update') {
                $code = trim($this->app->request->postString('code'));
                $service->updateCurrency(
                    $code,
                    $this->app->request->postString('name'),
                    $this->app->request->postString('symbol'),
                    $this->app->request->hasPost('enabled')
                );
                return '?edit=' . rawurlencode($code);
            }
            if ($action === 'delete') {
                $service->deleteCurrency($this->app->request->postString('code'));
                return '';
            }
            throw new \InvalidArgumentException('Некорректное действие валюты.');
        }

        if ($section === 'balances' && $action === 'adjust') {
            $login = trim($this->app->request->postString('login'));
            $reason = trim($this->app->request->postString('reason'));
            if ($login === '' || $reason === '') {
                throw new \InvalidArgumentException('Укажите аккаунт и причину операции.');
            }
            $account = $service->repository()->accountByLogin($login);
            if ($account === false) {
                throw new \InvalidArgumentException('Аккаунт OpenMU не найден.');
            }
            $amountRaw = $this->app->request->postString('amount');
            if (!ctype_digit($amountRaw) || (int) $amountRaw <= 0) {
                throw new \InvalidArgumentException('Сумма должна быть положительным целым числом.');
            }
            $amount = (int) $amountRaw;
            $currency = $this->app->request->postString('currency');
            $reference = $this->app->request->postString('reference');
            $direction = $this->app->request->postString('direction');

            if ($direction === 'credit') {
                $service->credit((string) $account['id'], $currency, $amount, 'admin', $reference, $reason);
                return '?login=' . rawurlencode($login);
            }
            if ($direction === 'debit') {
                if ($service->debit((string) $account['id'], $currency, $amount, 'admin', $reference, $reason) === null) {
                    throw new \InvalidArgumentException('Недостаточно средств для списания.');
                }
                return '?login=' . rawurlencode($login);
            }
            throw new \InvalidArgumentException('Некорректное направление операции.');
        }

        throw new \InvalidArgumentException('Некорректное действие кошелька.');
    }

    private function data(string $section, WalletService $service): array
    {
        $repository = $service->repository();
        if ($section === 'currencies') {
            $currencies = $repository->currenciesWithUsage();
            $edit = trim($this->app->request->queryString('edit'));
            $selected = null;
            if ($edit !== '') {
                foreach ($currencies as $currency) {
                    if ($currency['code'] === $edit) {
                        $selected = $currency;
                        break;
                    }
                }
                if ($selected === null) {
                    throw new HttpException(404, 'Currency not found.');
                }
            }

            return [
                'currencies' => $currencies,
                'selected' => $selected,
            ];
        }

        if ($section === 'balances') {
            $login = trim($this->app->request->queryString('login'));
            if ($login === '' && $this->app->request->isMethod('POST')) {
                $login = trim($this->app->request->postString('login'));
            }
            $account = $login === '' ? null : $repository->accountByLogin($login);
            return [
                'login' => $login,
                'account' => $account === false ? null : $account,
                'balances' => is_array($account) ? $repository->balancesForAccount((string) $account['id'], true) : [],
                'currencies' => $repository->currencies(true),
                'reference' => 'myopenmuweb.wallet:admin:' . bin2hex(random_bytes(16)),
            ];
        }

        return $this->historyData($repository);
    }

    private function historyData(WalletRepository $repository): array
    {
        $login = trim($this->app->request->queryString('login'));
        $account = $login === '' ? null : $repository->accountByLogin($login);
        $currency = trim($this->app->request->queryString('currency'));
        $source = trim($this->app->request->queryString('source'));
        $reference = trim($this->app->request->queryString('reference'));
        $page = max(1, (int) $this->app->request->queryString('page', '1'));
        $limit = 50;
        $filters = compact('login', 'currency', 'source', 'reference');

        $rows = [];
        $hasNext = false;
        if (!($login !== '' && $account === false)) {
            $rows = $repository->history(
                is_array($account) ? (string) $account['id'] : null,
                $currency,
                $source,
                $reference,
                $limit + 1,
                ($page - 1) * $limit
            );
            $hasNext = count($rows) > $limit;
            if ($hasNext) {
                $rows = array_slice($rows, 0, $limit);
            }
        }

        return [
            'filters' => $filters,
            'hasFilters' => array_filter($filters, static fn(string $value): bool => $value !== '') !== [],
            'accountMissing' => $login !== '' && $account === false,
            'currencies' => $repository->currencies(false),
            'rows' => $rows,
            'page' => $page,
            'pagination' => [
                'hasPrevious' => $page > 1,
                'hasNext' => $hasNext,
                'previousQuery' => $page > 1 ? $this->historyQuery($filters, $page - 1) : '',
                'nextQuery' => $hasNext ? $this->historyQuery($filters, $page + 1) : '',
            ],
        ];
    }

    private function historyQuery(array $filters, int $page): string
    {
        $query = array_filter($filters, static fn(mixed $value): bool => is_string($value) && $value !== '');
        if ($page > 1) {
            $query['page'] = $page;
        }

        return $query === [] ? '' : '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    private function labels(): array
    {
        $labels = $this->app->translator->get('admin', [], 'myopenmuweb.wallet');
        return is_array($labels) ? $labels : [];
    }
}
