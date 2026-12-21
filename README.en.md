# MyOpenMuWeb

[![PHP 8.2+](https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php&logoColor=white)](https://www.php.net/)
[![License: GPL v3](https://img.shields.io/badge/License-GPL%20v3-blue.svg)](LICENSE)
[![Module API 3](https://img.shields.io/badge/Module%20API-3-blue)](https://github.com/bogdasari4/MyOpenMuWeb/wiki/Modules#точки-расширения)

**English** · [Русский](README.md) · [Documentation (Wiki)](https://github.com/bogdasari4/MyOpenMuWeb/wiki) · [Changelog](CHANGELOG.md)

MyOpenMuWeb is an open-source, modular PHP CMS for [OpenMU](https://github.com/MUnique/OpenMU) game servers. It provides a public website, player account area and administration panel backed by PostgreSQL and the official OpenMU Admin API. No OpenMU source modification is required.

## Features

- Guided installation with database and API checks, language selection and private admin access.
- Player registration and sign-in, account/character information, password changes, reset, stat allocation and teleport.
- Character and guild rankings, character/guild profiles, configurable pages and sidebar blocks.
- News from RSS, Atom and JSON Feed; downloads with groups, mirrors and optional SHA-256 checksums.
- Administration, cache settings, Russian and English localization, Twig themes, request/cron scheduler.
- Module API 3: verified ZIP installation, lifecycle, migrations, routes, menus, API, templates, translations, assets, events, jobs and inter-module services. Optional Wallet 1.0.2 package sources are included.

## Requirements

PHP 8.2+, Composer, Apache (`mod_rewrite`, `.htaccess`, HTTPS outside real loopback), PostgreSQL used by OpenMU, official OpenMU Admin API and its API key. PHP needs PDO/`pdo_pgsql`, `intl`, SimpleXML, zlib, Sodium, OpenSSL and `allow_url_fopen`; GD is needed for guild marks. The installer checks the environment and writable paths.

## Quick start

```bash
git clone https://github.com/bogdasari4/MyOpenMuWeb.git
cd MyOpenMuWeb
composer install --no-dev --optimize-autoloader
```

Place the project root (with `index.php` and `.htaccess`) under Apache. Open `/install` at the chosen mount path, for example `http://localhost/myopenmuweb/install` on WAMP or `https://example.com/install` in production. Complete the wizard and save the private admin URL and one-time token securely. Do not copy deployment secrets into Git. Composer generates `App/Package`; installed modules and runtime data are not distributed.

For updates, back up PostgreSQL and the existing deployment and test migration separately. The legacy configuration layout is not supported by CORE-R1.

## Documentation

| Guide | Description |
| --- | --- |
| [Installation](https://github.com/bogdasari4/MyOpenMuWeb/wiki/Installation) | Setup and updates |
| [Administration](https://github.com/bogdasari4/MyOpenMuWeb/wiki/Administration) | Settings, scheduler, module management |
| [OpenMU](https://github.com/bogdasari4/MyOpenMuWeb/wiki/OpenMU) | API contract and compatibility |
| [Architecture](https://github.com/bogdasari4/MyOpenMuWeb/wiki/Architecture) | Core and project structure |
| [Modules](https://github.com/bogdasari4/MyOpenMuWeb/wiki/Modules) | Complete development guide, examples and extension API |
| [Hooks](https://github.com/bogdasari4/MyOpenMuWeb/wiki/Modules#точки-расширения) | Module API and events |
| [Templates](https://github.com/bogdasari4/MyOpenMuWeb/wiki/Templates) | Twig themes and localization |
| [Wallet](https://github.com/bogdasari4/MyOpenMuWeb/wiki/Wallet) | Optional Wallet module |
| [Troubleshooting](https://github.com/bogdasari4/MyOpenMuWeb/wiki/Troubleshooting) | Common errors and checks |

## Project status

Development checkpoint **CORE-R1**, module API **3**. The baseline source snapshot passed PHP lint (146 files) and the isolated installer first-screen smoke test. Real PostgreSQL/OpenMU integration and the complete regression suite are not yet verified; validate on a disposable account and a test deployment before production.

## Contributing and support

Read [CONTRIBUTING.md](CONTRIBUTING.md) and [SECURITY.md](SECURITY.md). Report ordinary bugs through [GitHub Issues](https://github.com/bogdasari4/MyOpenMuWeb/issues). Do not publish credentials or private security reports.

## License

Distributed under the GNU General Public License, version 3 (GPL-3.0-only). See [LICENSE](LICENSE). Third-party dependencies retain their respective licenses. MyOpenMuWeb is an independent project and is not the OpenMU server itself.

## Support the developer

Thanks to the developer :relaxed:

:credit_card: [donationalerts.com/r/bogdasar](https://www.donationalerts.com/r/bogdasar)

:small_blue_diamond: Toncoin: UQCAP5ywtqtW0Vz5PX9hhsZeHhJ0XN00FiP3qBs92KlW05oq

:dollar: USDT: TH6QEamrEcQArqfpWUV3PPz6TVXpNnSvbv

:moneybag: BTC: 1NzHox3KdeHVtgXaQQWpqi1WJQ29Mf81eM
