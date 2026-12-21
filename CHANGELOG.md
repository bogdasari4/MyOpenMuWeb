# Changelog

## 2026-12-21 — Module API examples

- Add two opt-in educational module packages demonstrating public API 3, admin CRUD, localization, lifecycle, migration, registrations and optional service integration.
- Document package assembly, verification and known limitations. No Core or default theme changes.
- PHP 8.2 lint: 12/12; package validation, isolated runtime registration, Twig compilation and owner rollback passed. Live PostgreSQL/OpenMU and actual CRUD not executed.

## 2026-12-21 — README language selection

- Made Russian the default repository README and moved the full English version to README.en.md.
- Added reciprocal language links and retained a compatibility link for README.ru.md.
- Extended the existing Apache rule to protect README.en.md.

## 2026-12-21 — Repository documentation and license metadata

- Added bilingual READMEs with links to the GitHub Wiki, contribution guidance and security reporting instructions.
- Aligned Composer license metadata and first-party PHP, Twig and CSS notices with the existing GPL v3 LICENSE; license text and dependency versions are unchanged.
- Kept deployment documentation outside the HTTP surface.
- No application behavior changes intended.

## 2026-12-21 — CORE-R1

Baseline: [c5cb843](https://github.com/bogdasari4/MyOpenMuWeb/commit/c5cb843510490a3e52224aab62ff289d24bc50d3). This is a development checkpoint, not a tagged semantic release.

### Added

- Guided installer and private administrator access.
- Administration, page/block settings, news, downloads and scheduler.
- Module API 3 with ZIP verification, lifecycle, migrations and optional services; Wallet 1.0.2 package sources.

### Changed and fixed

- Front controller, Kernel, service/repository separation, Twig and extension registries.
- Reset/Add Stats transaction and ownership checks, official API online guard, WarpInfo-based teleport and PostgreSQL server list.
- Updated rankings, localization, caching, responsive administration and deployment configuration.
- CSRF, rate limits, private runtime and excluded generated dependencies.

### Verification and limitations

- PHP lint: 146/146. First installer screen: HTTP 200.
- Live OpenMU/PostgreSQL and full regression suite not yet verified.
- Legacy deployment configuration requires separate migration testing.

See the [Wiki change history](https://github.com/bogdasari4/MyOpenMuWeb/wiki/Changelog) for details.
