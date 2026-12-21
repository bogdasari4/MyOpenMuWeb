# Демонстрационные модули (Module API 3)

| Пакет | Назначение |
|---|---|
| [myopenmuweb.example](myopenmuweb.example/) | Объявления: публичная страница, личный кабинет, админ CRUD, миграция, API, настройки, блок, ресурсы, кеш, события, планировщик, сервис |
| [myopenmuweb.example-consumer](myopenmuweb.example-consumer/) | Независимый потребитель опционального сервиса объявлений |

Это учебные пакеты, не встроенные модули CMS. Они не активируются автоматически.

## Сборка

Из корня каждого пакета создайте ZIP, содержащий `module.json`, `Src/` и (для основного примера) `Templates/`, `Assets/` в корне. Например в PowerShell:

```powershell
Compress-Archive -Path module.json,Src,Templates,Assets -DestinationPath example.zip
Get-FileHash example.zip -Algorithm SHA256
```

Для потребителя используйте только `module.json,Src`. Сохраните ZIP вне папки пакета или не включайте предыдущие ZIP при повторной сборке. Установите через Admin → Modules → Install, затем включите. Используйте отдельную тестовую CMS и тестовую PostgreSQL.

Проверки: оба ZIP приняты ModulePackageValidator(3); 12 PHP-файлов прошли lint PHP 8.2; регистрация обоих модулей, доступность опционального сервиса, отсутствие Wallet, Twig и rollback проверены изолированно. Настоящие SQL-миграции, HTTP CRUD и совместная работа с живым OpenMU не исполнялись.

[Документация Module API](https://github.com/bogdasari4/MyOpenMuWeb/wiki/Modules)
