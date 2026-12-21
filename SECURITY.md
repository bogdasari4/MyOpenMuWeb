# Security policy

MyOpenMuWeb is currently a development project. There is no published security maintenance SLA or verified production release. Test and review deployments before exposing them publicly.

## Reporting a vulnerability

Contact maintainer Bogdan Reva privately at the address listed in [composer.json](composer.json). If GitHub private vulnerability reporting is enabled, you may also use that facility. Do not post exploit details, credentials, private admin paths or player information in public issues.

Include the affected commit or module version, environment, minimal reproduction steps, impact, and sanitized evidence. Use an isolated test installation; do not test against third-party production servers without authorization.

## Deployment precautions

- Require HTTPS outside true loopback and restrict PostgreSQL and the OpenMU Admin API to trusted networks.
- Protect `Storage/runtime.json`, backups, module ZIPs and generated administrator credentials.
- Install modules only from trusted sources; verify SHA-256 against a value obtained independently.
- Keep PHP, Apache, Composer dependencies and OpenMU up to date; verify backups and integration before deployment.
