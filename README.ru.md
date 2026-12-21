# MyOpenMuWeb

[English](README.md) · **Русский** · [Документация](https://github.com/bogdasari4/MyOpenMuWeb/wiki) · [История изменений](CHANGELOG.md)

MyOpenMuWeb — открытая модульная CMS на PHP для игровых серверов [OpenMU](https://github.com/MUnique/OpenMU). Работает с PostgreSQL и официальным Admin API, не требует изменения исходников игрового сервера.

## Возможности

- Мастер установки, приватная админка, регистрация, вход и личный кабинет.
- Reset, Add Stats, Teleport, рейтинги персонажей и гильдий, информационные страницы.
- Новости RSS/Atom/JSON Feed, загрузки с зеркалами и SHA-256, настраиваемые страницы и блоки.
- Twig, русский и английский языки, кеш, планировщик request/cron.
- API модулей 3: установка ZIP, зависимости, миграции, хуки, сервисы; исходники опционального Wallet 1.0.2.

## Установка

Требуется PHP 8.2+, Composer, Apache с `mod_rewrite` и `.htaccess`, PostgreSQL OpenMU, доступ к Admin API с ключом, необходимые расширения PHP и права записи. Для публичного сайта необходим HTTPS; локальный HTTP разрешён только на loopback.

```bash
git clone https://github.com/bogdasari4/MyOpenMuWeb.git
cd MyOpenMuWeb
composer install --no-dev --optimize-autoloader
```

Разместите CMS под DocumentRoot и откройте `/install`, например `http://localhost/myopenmuweb/install`. Сохраните приватный адрес админки и выданный токен. `Storage/runtime.json`, активные модули, кеш и зависимости Composer не входят в репозиторий. Перед обновлением сделайте резервную копию и проверьте новую версию на тестовой установке.

## Wiki

- [Установка и обновление](https://github.com/bogdasari4/MyOpenMuWeb/wiki/Installation)
- [Администрирование](https://github.com/bogdasari4/MyOpenMuWeb/wiki/Administration)
- [OpenMU](https://github.com/bogdasari4/MyOpenMuWeb/wiki/OpenMU)
- [Архитектура ядра](https://github.com/bogdasari4/MyOpenMuWeb/wiki/Architecture)
- [Создание модулей](https://github.com/bogdasari4/MyOpenMuWeb/wiki/Modules)
- [Методы и хуки API](https://github.com/bogdasari4/MyOpenMuWeb/wiki/Hooks)
- [Шаблоны и локализация](https://github.com/bogdasari4/MyOpenMuWeb/wiki/Templates)
- [Wallet](https://github.com/bogdasari4/MyOpenMuWeb/wiki/Wallet)
- [Диагностика](https://github.com/bogdasari4/MyOpenMuWeb/wiki/Troubleshooting)

## Статус

CORE-R1, API модулей 3. Базовый снимок: PHP lint 146/146, первый экран инсталлятора HTTP 200. Полная проверка с живым OpenMU и регрессионный набор остаются открытыми.

## Участие в проекте

[Правила участия](CONTRIBUTING.md) · [Безопасность](SECURITY.md) · [Ошибки и предложения](https://github.com/bogdasari4/MyOpenMuWeb/issues)

## Лицензия

GNU GPL v3 (GPL-3.0-only), полный текст — [LICENSE](LICENSE). Сторонние зависимости сохраняют собственные лицензии.
