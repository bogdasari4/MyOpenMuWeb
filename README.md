# MyOpenMuWeb

[![PHP 8.2+](https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php&logoColor=white)](https://www.php.net/)
[![License: GPL v3](https://img.shields.io/badge/License-GPL%20v3-blue.svg)](LICENSE)
[![Module API 3](https://img.shields.io/badge/Module%20API-3-blue)](https://github.com/bogdasari4/MyOpenMuWeb/wiki/Modules#точки-расширения)

**Русский** · [English](README.en.md) · [Документация (Wiki)](https://github.com/bogdasari4/MyOpenMuWeb/wiki) · [История изменений](CHANGELOG.md)

MyOpenMuWeb — открытая модульная CMS на PHP для игровых серверов [OpenMU](https://github.com/MUnique/OpenMU). Включает публичный сайт, личный кабинет игрока и административную панель. Работает с PostgreSQL и официальным OpenMU Admin API, не требует изменения исходников игрового сервера.

## Возможности

- Мастер установки с проверкой БД и API, выбором языка и приватным доступом к админке.
- Регистрация, вход, информация об аккаунте и персонажах, смена пароля, сбросы (Reset), распределение очков (Add Stats) и телепортация (Teleport).
- Рейтинги персонажей и гильдий, информационные страницы, настраиваемые страницы и боковые блоки.
- Новости RSS, Atom и JSON Feed; загрузки с группами, зеркалами и опциональными SHA-256.
- Администрирование, кеширование, русский и английский языки, Twig-шаблоны и планировщик request/cron.
- API модулей 3: проверка ZIP, жизненный цикл, миграции, маршруты, меню, API, шаблоны, переводы, ресурсы, события, задачи и межмодульные сервисы. В комплекте исходники опционального модуля Wallet 1.0.2.

## Требования

PHP 8.2+, Composer, Apache (`mod_rewrite`, `.htaccess`, HTTPS за пределами настоящего loopback), PostgreSQL OpenMU, официальный Admin API и его ключ. Расширения PHP: PDO/`pdo_pgsql`, `intl`, SimpleXML, zlib, Sodium, OpenSSL; параметр `allow_url_fopen`. Для гербов гильдий требуется GD. Инсталлятор проверяет окружение и права записи.

## Быстрая установка

```bash
git clone https://github.com/bogdasari4/MyOpenMuWeb.git
cd MyOpenMuWeb
composer install --no-dev --optimize-autoloader
```

Разместите корень проекта (с `index.php` и `.htaccess`) под Apache. Откройте `/install` по выбранному адресу, например `http://localhost/myopenmuweb/install` на WAMP или `https://example.com/install` на сервере. Завершите установку и сохраните приватный адрес админки и одноразовый токен в защищённом месте. Не публикуйте секреты установки в Git. Composer создаёт `App/Package`; установленные модули и рабочие данные не поставляются в репозитории.

Перед обновлением сделайте резервную копию PostgreSQL и текущей установки, проверьте миграцию отдельно. CORE-R1 не поддерживает устаревшую структуру конфигурации.

## Документация

| Раздел | Содержание |
| --- | --- |
| [Установка и обновление](https://github.com/bogdasari4/MyOpenMuWeb/wiki/Installation) | Развёртывание и обновления |
| [Администрирование](https://github.com/bogdasari4/MyOpenMuWeb/wiki/Administration) | Настройки, планировщик, управление модулями |
| [OpenMU](https://github.com/bogdasari4/MyOpenMuWeb/wiki/OpenMU) | Контракт API и совместимость |
| [Архитектура ядра](https://github.com/bogdasari4/MyOpenMuWeb/wiki/Architecture) | Структура проекта и ядра |
| [Разработка модулей](https://github.com/bogdasari4/MyOpenMuWeb/wiki/Modules) | Полное руководство, примеры и API расширений |
| [Хуки и API](https://github.com/bogdasari4/MyOpenMuWeb/wiki/Modules#точки-расширения) | API модулей и события |
| [Шаблоны и локализация](https://github.com/bogdasari4/MyOpenMuWeb/wiki/Templates) | Twig, темы и переводы |
| [Wallet](https://github.com/bogdasari4/MyOpenMuWeb/wiki/Wallet) | Опциональный модуль кошелька |
| [Диагностика](https://github.com/bogdasari4/MyOpenMuWeb/wiki/Troubleshooting) | Типичные ошибки и проверки |

## Статус проекта

Этап разработки **CORE-R1**, API модулей **3**. Базовый снимок исходников прошёл проверку PHP lint (146/146 файлов) и проверку первого экрана инсталлятора (HTTP 200). Интеграция с живым PostgreSQL/OpenMU и полный регрессионный набор ещё не проверены. Перед рабочим развёртыванием выполните проверки на тестовой установке с отдельным игровым аккаунтом.

## Участие в проекте

Ознакомьтесь с [правилами участия](CONTRIBUTING.md) и [политикой безопасности](SECURITY.md). Об обычных ошибках сообщайте через [GitHub Issues](https://github.com/bogdasari4/MyOpenMuWeb/issues). Не публикуйте учётные данные и закрытые отчёты об уязвимостях.

## Лицензия

GNU General Public License, версия 3 (GPL-3.0-only). Полный текст — [LICENSE](LICENSE). Сторонние зависимости сохраняют собственные лицензии. MyOpenMuWeb — независимый проект, а не сам игровой сервер OpenMU.

## Поддержка разработчика

Спасибо за поддержку проекта!

:credit_card: [donationalerts.com/r/bogdasar](https://www.donationalerts.com/r/bogdasar)

:small_blue_diamond: Toncoin: UQCAP5ywtqtW0Vz5PX9hhsZeHhJ0XN00FiP3qBs92KlW05oq

:dollar: USDT: TH6QEamrEcQArqfpWUV3PPz6TVXpNnSvbv

:moneybag: BTC: 1NzHox3KdeHVtgXaQQWpqi1WJQ29Mf81eM
