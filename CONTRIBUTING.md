# Contributing to MyOpenMuWeb

1. Read the [architecture and module documentation](https://github.com/bogdasari4/MyOpenMuWeb/wiki).
2. Fork the repository, create a focused branch and use PHP 8.2 or newer. Install dependencies with Composer.
3. Keep changes small, respect Core/Module boundaries, preserve existing translations and do not bypass authentication, CSRF or the OpenMU offline guard.
4. Run `php -l` on changed PHP files, check affected screens and test database/API changes on a disposable OpenMU installation. Report checks performed and checks still pending.
5. Open a pull request describing the problem, implementation, migration or compatibility impact and tests. Update the changelog and Wiki when the public contract changes.

Do not commit `Storage/runtime.json`, installed modules, generated dependencies, caches, API keys, passwords, private admin URLs or real player data. Preserve existing copyright and license notices. Contributions to the project are made under its existing [LICENSE](LICENSE).

Report vulnerabilities according to [SECURITY.md](SECURITY.md), not in public issues.
