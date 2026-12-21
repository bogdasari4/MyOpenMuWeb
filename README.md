# MyOpenMuWeb

![2](https://i.imgur.com/sz3odHC.png)

MyOpenMuWeb is an open source content management system (CMS) for the [MUnique/OpenMU](https://github.com/MUnique/OpenMU) server based on PostgreSQL.

### Current status of the project
> This project is currently **under development**. You can try the current state using the available git image.

<details>
<summary>What is ready for today! (click to expand)</summary>
  
- [ ] Site pages
  - [x] SignUp
    - [ ] Account verification
  - [x] SigIn
    - [ ] Forgot your password
  - [x] Personal Area
    - [x] Information
    - [x] Change password
    - [x] Rests
    - [x] Add stats
    - [x] Teleport
  - [x] Rankings
    - [x] Characters (top %) [^1]
    - [x] Guilds (top %) [^1]
  - [x] About the character
  - [x] About the guild
  - [x] Downloads
  - [x] About
- [x] Engine
  - [x] Switch language
    - [x] Russian
    - [x] English
  - [x] Page caching [^2] 
</details>

### Quick setup

Install PHP dependencies from the repository root with `composer install --no-dev --optimize-autoloader` (PHP 8.2 or newer and the required PHP extensions). Composer generates `App/Package`; generated dependencies are not tracked in Git.
Place the project directory under the web server root so that its own root contains `index.php` and `.htaccess`. The application can be mounted either at the domain root or in a subdirectory such as `/myopenmuweb`; the Core detects that mount path and generates routes, assets, forms and cookies underneath it. All dynamic requests still enter through the single root `index.php`.

`.htaccess` requires Apache rewrite support and directory overrides. HTTPS stays mandatory for non-local traffic. A real loopback request through `localhost`, `127.0.0.1` or `::1` may use HTTP so a local workstation install does not need a development TLS certificate.

On a fresh installation open the application `/install` route, for example `http://localhost/myopenmuweb/install` locally or `https://example.com/install` in production. The first screen discovers the installed catalogs from `App/Language` and lets the operator choose the installation language before any requirement or connection step. The choice uses the normal `LanguageCode` browser cookie and does not silently change the site default language.

The built-in installer then:

1. checks the current engine requirements, including PHP 8.2+, `pdo_pgsql`, `intl`, OpenSSL, the transport policy and write access to the required runtime directories;
2. verifies the PostgreSQL connection and the OpenMU table surface used by MyOpenMuWeb;
3. verifies the official OpenMU Admin API with the provided API key;
4. stores one installation-owned configuration in `Storage/runtime.json`;
5. generates a random admin URL and a high-entropy administrator token.

`runtime.json` is generated only by the installer, is excluded from Git and contains the PostgreSQL credentials plus OpenMU API settings for that installation. The administrator token itself is shown once; only its SHA-256 hash is stored. The old split `cdb.json`, `openmu.runtime.json` and `OPENMU_API_KEY` environment path are not supported.

Static application configuration lives in `App/Config`, localization catalogs live in `App/Language`, and writable instance state lives in `Storage`.

### Optional Wallet module (1.0.2)

The Wallet package sources are in `App/ModulePackages/myopenmuweb.wallet/`. Create a ZIP containing the contents of that directory (`module.json`, `Src` and `Templates` at the archive root), and install it through the Core Module Manager using its package verification workflow. Do not copy it directly into the live `Modules` directory. No installed module registry or database state is distributed.

### Module integrations
Modules declare hard requirements in `dependencies` and optional integrations in `optionalDependencies`. A module can publish a narrow runtime service through `ModuleExtensions::provide()`; another module may resolve it through `ModuleContext::optionalService()` only when that provider was explicitly declared as an optional dependency, is enabled, satisfies the declared version constraint, and booted successfully. Missing or failed optional providers do not prevent the consumer module from running. Current `CORE_MODULE_API` is 3.

Modules may declare an optional `databasePrefix` (PascalCase, for example `Wallet` or `Voting`) for tables owned by that module in the shared `myopenmuweb` PostgreSQL schema. `ModuleContext::table()` and `ModuleLifecycleContext::table()` resolve safe qualified names such as `"myopenmuweb"."WalletBalance"`. Prefixes cannot overlap another installed or preserved module owner, and `Core` is reserved. OpenMU schemas remain accessible through the existing Core services/Database for trusted modules such as reset or market modules; cross-module MyOpenMuWeb data should be consumed through declared module services rather than direct table coupling. `Uninstall -> Preserve data` retains the ownership marker and tables, while `Purge data` removes only tables under that module prefix and is completed by recovery if interrupted.

Admin workspaces for enabled modules register one item in the owner-aware `admin.extensions` menu group. The Core admin sidebar renders that group under the `Расширения` section after the complete Primary section; internal module sections belong inside the module page (for example as tabs) rather than expanding the global sidebar. Modules remain installed, updated, disabled and removed only through the existing Module Manager.

### Downloads page
The built-in Downloads page is managed under **Admin → Settings → Pages → Downloads**. Downloads are organized into ordered groups and files, each file can expose multiple HTTP/HTTPS mirrors, optional version/size/update date metadata and an optional SHA-256 checksum. Group titles, file names and descriptions are localized against the installed `App/Language/*` catalogs with runtime fallback to the site default language. Disabled groups/files remain stored as drafts but are not rendered publicly. The configuration stays page-owned in `App/Config/pages.json`; no database table or server-side binary upload path is introduced.

### Main-page news sources
The main page news feed is managed under **Admin → Settings → Pages → Main** or through the **News** shortcut in the Primary admin section. It can aggregate up to five external RSS 2.0, Atom or JSON Feed sources, with automatic format detection, one global item limit, deduplication, date sorting and isolated source failures. External feed fetching is public-network only: private/loopback targets are rejected, redirects are revalidated manually, response size and time are bounded, and XML parsing is performed from the downloaded body with network access disabled. The existing `cache.main` policy remains authoritative; no HTML scraper, database table, scheduler or new module API is introduced.

### OpenMU runtime API
MyOpenMuWeb uses the official OpenMU Admin API for authoritative online-account checks before Reset, Add Stats and Teleport. No OpenMU source modification is required. The installer saves the Admin API base URL and API key in the single runtime configuration, and the application calls `GET /api/is-online/{accountName}` with the `X-Api-Key` header. If online state cannot be verified, character mutations fail closed.

The server list reads `NetworkPort` values from OpenMU PostgreSQL. The installer stores only the deployment host used to probe those database ports; it does not duplicate the port list. Public Teleport stores only an allow-list of OpenMU `WarpInfo.Index` values; map names and gate coordinates are resolved from the selected character's OpenMU `GameConfiguration`.
Admin Teleport settings resolve human-readable destination names from the current OpenMU `GameServerDefinition`, `WarpInfo`, `ExitGate` and `GameMapDefinition` data and present them as a checkbox multiselect; only the selected indexes remain persisted. Reset settings expose `account.reset.requirements[]` as a collapsible range list with add/remove/edit support while retaining the same runtime configuration shape.

### Live OpenMU integration status

The live integration test suite is not included in this source snapshot. Real PostgreSQL and OpenMU Admin API compatibility must be verified against a disposable game account and character before production deployment.

### Screenshots
<details>
<summary>Adaptation of the template for a desktop computer (click to expand)</summary>

![Adaptation of the template for a desktop computer](https://i.imgur.com/EYHAUnm.png)
![Adaptation of the template for a desktop computer](https://i.imgur.com/hIrQOvz.jpg)

</details>
<details>
<summary>Adaptation of the template for smartphones (click to expand)</summary>
  
![Adaptation of the template for smartphones](https://i.imgur.com/HjOQtzM.jpg)
</details>

### For coffee :coffee:
Thanks to the developer :relaxed:

:credit_card: [donationalerts.com/r/bogdasar](https://www.donationalerts.com/r/bogdasar)

:small_blue_diamond: Toncoin: UQCAP5ywtqtW0Vz5PX9hhsZeHhJ0XN00FiP3qBs92KlW05oq

:dollar: USDT: TH6QEamrEcQArqfpWUV3PPz6TVXpNnSvbv

:moneybag: BTC: 1NzHox3KdeHVtgXaQQWpqi1WJQ29Mf81eM

[^1]: Number of lines in the request, *set by user*.
[^2]: Only pages that use database queries. Cache lifetime *set by user* for each page.

