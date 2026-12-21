<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace MyOpenMuWeb\Wallet\Translation;

final class Translations
{
    public static function english(): array
    {
        return [
            'menu' => 'Wallet',
            'page' => [
                'title' => 'My Wallet',
                'subtitle' => 'Internal MyOpenMuWeb currencies for your account.',
                'recent' => 'Recent operations',
                'empty' => 'No wallet operations yet.',
                'noBalances' => 'No wallet currencies are available yet.',
                'date' => 'Date',
                'currency' => 'Currency',
                'change' => 'Change',
                'reason' => 'Reason',
            ],
            'admin' => [
                'title' => 'Wallet',
                'subtitle' => 'Internal MyOpenMuWeb currencies and operation ledger.',
                'currencies' => 'Currencies',
                'currency' => 'Currency',
                'balances' => 'Balances',
                'history' => 'History',
                'create' => 'Create currency',
                'newCurrency' => 'New currency',
                'editCurrency' => 'Edit currency',
                'edit' => 'Edit',
                'cancel' => 'Cancel',
                'adjust' => 'Adjust balance',
                'code' => 'Code',
                'name' => 'Name',
                'symbol' => 'Symbol',
                'status' => 'Status',
                'active' => 'Active',
                'inactive' => 'Disabled',
                'enabled' => 'Enabled',
                'createButton' => 'Create',
                'save' => 'Save',
                'delete' => 'Delete',
                'usageBalances' => 'Balances',
                'usageOperations' => 'Operations',
                'noCurrencies' => 'No currencies created yet.',
                'noCurrenciesHint' => 'Create the first internal site currency using the form on the right.',
                'noActiveCurrencies' => 'There are no active currencies available for balance adjustments.',
                'findAccount' => 'Find account',
                'find' => 'Find',
                'accountNotFound' => 'Account not found.',
                'amount' => 'Amount',
                'operation' => 'Operation',
                'credit' => 'Credit',
                'debit' => 'Debit',
                'reason' => 'Reason',
                'execute' => 'Execute',
                'account' => 'Account',
                'allCurrencies' => 'All currencies',
                'source' => 'Source',
                'reference' => 'Reference',
                'filters' => 'Filters',
                'filter' => 'Apply',
                'reset' => 'Reset',
                'date' => 'Date',
                'change' => 'Change',
                'balance' => 'Balance',
                'noOperations' => 'No operations found.',
                'previous' => 'Previous',
                'next' => 'Next',
                'pageNumber' => 'Page',
            ],
        ];
    }

    public static function russian(): array
    {
        return [
            'menu' => 'Кошелёк',
            'page' => [
                'title' => 'Мой кошелёк',
                'subtitle' => 'Внутренние валюты MyOpenMuWeb вашего аккаунта.',
                'recent' => 'Последние операции',
                'empty' => 'Операций в кошельке пока нет.',
                'noBalances' => 'В кошельке пока нет доступных валют.',
                'date' => 'Дата',
                'currency' => 'Валюта',
                'change' => 'Изменение',
                'reason' => 'Причина',
            ],
            'admin' => [
                'title' => 'Кошелёк',
                'subtitle' => 'Внутренние валюты и журнал операций MyOpenMuWeb.',
                'currencies' => 'Валюты',
                'currency' => 'Валюта',
                'balances' => 'Балансы',
                'history' => 'История',
                'create' => 'Создать валюту',
                'newCurrency' => 'Новая валюта',
                'editCurrency' => 'Редактировать валюту',
                'edit' => 'Изменить',
                'cancel' => 'Отмена',
                'adjust' => 'Корректировка баланса',
                'code' => 'Код',
                'name' => 'Название',
                'symbol' => 'Символ',
                'status' => 'Статус',
                'active' => 'Активна',
                'inactive' => 'Отключена',
                'enabled' => 'Включена',
                'createButton' => 'Создать',
                'save' => 'Сохранить',
                'delete' => 'Удалить',
                'usageBalances' => 'Балансов',
                'usageOperations' => 'Операций',
                'noCurrencies' => 'Валюты ещё не созданы.',
                'noCurrenciesHint' => 'Создайте первую внутреннюю валюту сайта с помощью формы справа.',
                'noActiveCurrencies' => 'Нет активных валют, доступных для корректировки баланса.',
                'findAccount' => 'Найти аккаунт',
                'find' => 'Найти',
                'accountNotFound' => 'Аккаунт не найден.',
                'amount' => 'Сумма',
                'operation' => 'Операция',
                'credit' => 'Начислить',
                'debit' => 'Списать',
                'reason' => 'Причина',
                'execute' => 'Выполнить',
                'account' => 'Аккаунт',
                'allCurrencies' => 'Все валюты',
                'source' => 'Источник',
                'reference' => 'Reference',
                'filters' => 'Фильтры',
                'filter' => 'Применить',
                'reset' => 'Сбросить',
                'date' => 'Дата',
                'change' => 'Изменение',
                'balance' => 'Баланс',
                'noOperations' => 'Операции не найдены.',
                'previous' => 'Назад',
                'next' => 'Далее',
                'pageNumber' => 'Страница',
            ],
        ];
    }
}
