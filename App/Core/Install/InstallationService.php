<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Install;

use App\Core\Config\ConfigRepository;
use App\Core\Database\{Database, DatabaseProbeException};
use App\Core\Http\ExternalUrl;
use App\Core\Http\Request;
use App\Core\Paths;
use App\Core\Service\{OpenMuAdminApi, OpenMuAdminApiException};
use App\Core\Security\AdminAccessGenerator;

final class InstallationService
{
    private const RUNTIME_CONFIG = 'runtime';
    private const RUNTIME_SCHEMA = 1;
    private const PHP_MIN_VERSION_ID = 80200;
    private const ADMIN_API_TIMEOUT = 3;
    private const GAME_SERVER_TIMEOUT = 5;

    public function __construct(
        private readonly Paths $paths,
        private readonly ConfigRepository $config,
        private readonly Database $database,
        private readonly OpenMuAdminApi $openMu
    ) {
    }

    public function isInstalled(): bool
    {
        if (!$this->config->exists(self::RUNTIME_CONFIG)) {
            return false;
        }

        $this->assertRuntime($this->config->get(self::RUNTIME_CONFIG));
        return true;
    }

    /** @return list<array{key:string,labelKey:string,labelParams:array<string,scalar|null>,passed:bool,detailKey:string,detailParams:array<string,scalar|null>}> */
    public function requirements(Request $request): array
    {
        $requirements = [
            $this->requirement('php', 'install.requirements.labels.php', ['version' => '8.2'], PHP_VERSION_ID >= self::PHP_MIN_VERSION_ID, 'install.requirements.details.value', ['value' => PHP_VERSION]),
            $this->extensionRequirement('pdo', 'PDO', extension_loaded('pdo')),
            $this->extensionRequirement('pdo_pgsql', 'PDO PostgreSQL', extension_loaded('pdo_pgsql')),
            $this->extensionRequirement('intl', 'PHP Intl', extension_loaded('intl')),
            $this->extensionRequirement('simplexml', 'PHP SimpleXML', function_exists('simplexml_load_file')),
            $this->extensionRequirement('zlib', 'PHP zlib', function_exists('gzinflate')),
            $this->extensionRequirement('sodium', 'PHP Sodium', function_exists('sodium_crypto_sign_verify_detached')),
            $this->extensionRequirement('openssl', 'OpenSSL', extension_loaded('openssl')),
            $this->coreFunctionsRequirement(),
            $this->requirement(
                'url_fopen',
                'install.requirements.labels.literal',
                ['value' => 'allow_url_fopen'],
                filter_var(ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOL),
                filter_var(ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOL)
                    ? 'install.requirements.details.enabled'
                    : 'install.requirements.details.disabled'
            ),
            $this->transportRequirement($request),
        ];

        foreach ([
            'config' => $this->paths->config(),
            'storage' => $this->paths->storage(),
            'cache' => $this->paths->cache(),
            'rate_limit' => $this->paths->rateLimit(),
            'modules' => $this->paths->modules(),
            'module_data' => $this->paths->moduleData(),
        ] as $key => $directory) {
            $passed = $this->directoryWritable($directory);
            $requirements[] = $this->requirement(
                'write_' . $key,
                'install.requirements.labels.write',
                ['path' => $this->relativePath($directory)],
                $passed,
                $passed ? 'install.requirements.details.writable' : 'install.requirements.details.notWritable'
            );
        }

        return $requirements;
    }

    private function transportRequirement(Request $request): array
    {
        if ($request->isSecure()) {
            return $this->requirement('https', 'install.requirements.labels.literal', ['value' => 'HTTPS'], true, 'install.requirements.details.enabled');
        }

        if ($request->isLoopbackRequest()) {
            return $this->requirement('https', 'install.requirements.labels.literal', ['value' => 'HTTPS'], true, 'install.requirements.details.localHttp');
        }

        return $this->requirement('https', 'install.requirements.labels.literal', ['value' => 'HTTPS'], false, 'install.requirements.details.httpsRequired');
    }

    public function requirementsSatisfied(Request $request): bool
    {
        foreach ($this->requirements($request) as $requirement) {
            if (!$requirement['passed']) {
                return false;
            }
        }

        return true;
    }

    /** @return array{host:string,port:int,dbname:string,user:string,password:string} */
    public function testDatabase(array $input): array
    {
        $database = $this->normalizeDatabase($input);
        try {
            $this->database->testConnection($database);
        } catch (DatabaseProbeException $exception) {
            throw new InstallationException(
                'install.errors.databaseOpenMuTable',
                ['table' => $exception->table()],
                $exception
            );
        } catch (\PDOException $exception) {
            [$key, $parameters] = $this->databaseConnectionError($exception);
            throw new InstallationException($key, $parameters, $exception);
        }

        return $database;
    }

    /** @return array{adminApi:array{baseUrl:string,apiKey:string,timeout:int},gameServerProbe:array{host:string,timeout:int}} */
    public function testServerApi(array $input): array
    {
        $server = $this->normalizeServerApi($input);
        try {
            $this->openMu->testConnection($server['adminApi']);
        } catch (OpenMuAdminApiException $exception) {
            $key = match ($exception->reason()) {
                OpenMuAdminApiException::INVALID_JSON => 'install.errors.apiInvalidJson',
                OpenMuAdminApiException::CONTRACT_MISMATCH => 'install.errors.apiContractMismatch',
                default => 'install.errors.apiRequestFailed',
            };
            throw new InstallationException($key, [], $exception);
        }
        return $server;
    }

    /** @return array{adminPath:string,token:string} */
    public function install(array $database, array $server): array
    {
        if ($this->config->exists(self::RUNTIME_CONFIG)) {
            throw new \LogicException('MyOpenMuWeb is already installed.');
        }

        $database = $this->testDatabase($database);
        $server = $this->testServerApi($server);

        $token = AdminAccessGenerator::token();
        $adminPath = AdminAccessGenerator::path();
        $runtime = [
            'schema' => self::RUNTIME_SCHEMA,
            'database' => $database,
            'openmu' => $server,
            'admin' => [
                'path' => $adminPath,
                'tokenHash' => hash('sha256', $token),
            ],
        ];

        $this->assertRuntime($runtime);
        $this->config->save(self::RUNTIME_CONFIG, $runtime, 0600);

        return ['adminPath' => $adminPath, 'token' => $token];
    }

    public function adminPath(): string
    {
        $runtime = $this->runtime();
        return $runtime['admin']['path'];
    }

    public function verifyAdminToken(string $token): bool
    {
        $token = trim($token);
        if ($token === '' || strlen($token) > 256) {
            return false;
        }

        $runtime = $this->runtime();
        return hash_equals($runtime['admin']['tokenHash'], hash('sha256', $token));
    }

    /** @return array{schema:int,database:array{host:string,port:int,dbname:string,user:string,password:string},openmu:array{adminApi:array{baseUrl:string,apiKey:string,timeout:int},gameServerProbe:array{host:string,timeout:int}},admin:array{path:string,tokenHash:string}} */
    public function runtime(): array
    {
        if (!$this->config->exists(self::RUNTIME_CONFIG)) {
            throw new \RuntimeException('Runtime configuration is not installed.');
        }

        $runtime = $this->config->get(self::RUNTIME_CONFIG);
        $this->assertRuntime($runtime);
        return $runtime;
    }

    /** @return array{key:string,labelKey:string,labelParams:array<string,scalar|null>,passed:bool,detailKey:string,detailParams:array<string,scalar|null>} */
    private function coreFunctionsRequirement(): array
    {
        $functions = [
            'session_start',
            'hash',
            'hash_equals',
            'random_bytes',
            'filter_var',
            'ctype_digit',
            'json_encode',
            'json_decode',
        ];
        $missing = array_values(array_filter($functions, static fn(string $function): bool => !function_exists($function)));

        return $this->requirement(
            'php_core_functions',
            'install.requirements.labels.coreFunctions',
            [],
            $missing === [],
            $missing === [] ? 'install.requirements.details.available' : 'install.requirements.details.missingFunctions',
            $missing === [] ? [] : ['functions' => implode(', ', $missing)]
        );
    }

    /** @return array{key:string,labelKey:string,labelParams:array<string,scalar|null>,passed:bool,detailKey:string,detailParams:array<string,scalar|null>} */
    private function extensionRequirement(string $key, string $label, bool $passed): array
    {
        return $this->requirement(
            $key,
            'install.requirements.labels.literal',
            ['value' => $label],
            $passed,
            $passed ? 'install.requirements.details.available' : 'install.requirements.details.missing'
        );
    }

    /** @param array<string,scalar|null> $labelParams @param array<string,scalar|null> $detailParams
     *  @return array{key:string,labelKey:string,labelParams:array<string,scalar|null>,passed:bool,detailKey:string,detailParams:array<string,scalar|null>}
     */
    private function requirement(
        string $key,
        string $labelKey,
        array $labelParams,
        bool $passed,
        string $detailKey,
        array $detailParams = []
    ): array {
        return compact('key', 'labelKey', 'labelParams', 'passed', 'detailKey', 'detailParams');
    }

    private function directoryWritable(string $directory): bool
    {
        if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
            return false;
        }
        if (!is_writable($directory)) {
            return false;
        }

        $probe = rtrim($directory, '/\\') . DIRECTORY_SEPARATOR . '.install-write-' . bin2hex(random_bytes(4));
        try {
            return @file_put_contents($probe, 'ok', LOCK_EX) !== false;
        } finally {
            if (is_file($probe)) {
                @unlink($probe);
            }
        }
    }

    private function relativePath(string $path): string
    {
        $root = $this->paths->root();
        $normalized = str_replace('\\', '/', $path);
        $normalizedRoot = str_replace('\\', '/', $root);
        return rtrim(str_starts_with($normalized, $normalizedRoot) ? substr($normalized, strlen($normalizedRoot)) : $normalized, '/');
    }

    /** @return array{host:string,port:int,dbname:string,user:string,password:string} */
    private function normalizeDatabase(array $input): array
    {
        $host = trim((string) ($input['host'] ?? ''));
        $port = filter_var($input['port'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
        $dbname = trim((string) ($input['dbname'] ?? ''));
        $user = trim((string) ($input['user'] ?? ''));
        $password = $input['password'] ?? '';

        if ($host === '' || strlen($host) > 255 || $port === false || $dbname === '' || strlen($dbname) > 255 || $user === '' || strlen($user) > 255 || !is_string($password) || strlen($password) > 1024) {
            throw new \InvalidArgumentException('install.errors.invalidDatabase');
        }
        if (str_contains($host, ';') || str_contains($dbname, ';') || preg_match('/[\r\n\0]/', $host . $dbname . $user . $password) === 1) {
            throw new \InvalidArgumentException('install.errors.invalidDatabase');
        }

        return [
            'host' => $host,
            'port' => $port,
            'dbname' => $dbname,
            'user' => $user,
            'password' => $password,
        ];
    }

    /** @return array{0:string,1:array<string,scalar|null>} */
    private function databaseConnectionError(\PDOException $exception): array
    {
        $state = strtoupper((string) $exception->getCode());
        if ($state === '' && preg_match('/SQLSTATE\[([0-9A-Z]{5})\]/i', $exception->getMessage(), $matches) === 1) {
            $state = strtoupper($matches[1]);
        }

        return match ($state) {
            '08001', '08004', '08006' => ['install.errors.databaseUnavailable', []],
            '28P01' => ['install.errors.databaseAuthFailed', []],
            '3D000' => ['install.errors.databaseMissing', []],
            default => $state === ''
                ? ['install.errors.databaseConnectionFailed', []]
                : ['install.errors.databaseConnectionFailedState', ['state' => $state]],
        };
    }

    /** @return array{adminApi:array{baseUrl:string,apiKey:string,timeout:int},gameServerProbe:array{host:string,timeout:int}} */
    private function normalizeServerApi(array $input): array
    {
        $baseUrl = ExternalUrl::http(trim((string) ($input['baseUrl'] ?? '')));
        $apiKey = trim((string) ($input['apiKey'] ?? ''));
        $host = trim((string) ($input['gameServerHost'] ?? ''));
        $baseUrlParts = $baseUrl === null ? null : parse_url($baseUrl);

        if ($baseUrl === null || !is_array($baseUrlParts) || isset($baseUrlParts['query']) || isset($baseUrlParts['fragment'])
            || strlen($apiKey) < 32 || strlen($apiKey) > 512 || preg_match('/[\r\n\0]/', $apiKey) === 1) {
            throw new \InvalidArgumentException('install.errors.invalidApi');
        }
        if ($host === '' || strlen($host) > 255 || preg_match('/\s/', $host) === 1 || str_contains($host, '/') || str_contains($host, '\\') || str_contains($host, "\0")) {
            throw new \InvalidArgumentException('install.errors.invalidGameServerHost');
        }

        return [
            'adminApi' => [
                'baseUrl' => rtrim($baseUrl, '/'),
                'apiKey' => $apiKey,
                'timeout' => self::ADMIN_API_TIMEOUT,
            ],
            'gameServerProbe' => [
                'host' => $host,
                'timeout' => self::GAME_SERVER_TIMEOUT,
            ],
        ];
    }


    private function assertRuntime(array $runtime): void
    {
        $this->assertExactKeys($runtime, ['schema', 'database', 'openmu', 'admin'], 'runtime');
        if (($runtime['schema'] ?? null) !== self::RUNTIME_SCHEMA) {
            throw new \RuntimeException('Unsupported runtime configuration schema.');
        }

        if (!is_array($runtime['database'] ?? null)) {
            throw new \RuntimeException('Invalid runtime database configuration.');
        }
        $database = $this->normalizeDatabase($runtime['database']);
        $this->assertExactKeys($runtime['database'], array_keys($database), 'runtime.database');

        $openmu = $runtime['openmu'] ?? null;
        if (!is_array($openmu) || !is_array($openmu['adminApi'] ?? null) || !is_array($openmu['gameServerProbe'] ?? null)) {
            throw new \RuntimeException('Invalid runtime OpenMU configuration.');
        }
        $this->assertExactKeys($openmu, ['adminApi', 'gameServerProbe'], 'runtime.openmu');
        $this->assertExactKeys($openmu['adminApi'], ['baseUrl', 'apiKey', 'timeout'], 'runtime.openmu.adminApi');
        $this->assertExactKeys($openmu['gameServerProbe'], ['host', 'timeout'], 'runtime.openmu.gameServerProbe');

        $server = $this->normalizeServerApi([
            'baseUrl' => $openmu['adminApi']['baseUrl'] ?? null,
            'apiKey' => $openmu['adminApi']['apiKey'] ?? null,
            'gameServerHost' => $openmu['gameServerProbe']['host'] ?? null,
        ]);
        if (($openmu['adminApi']['timeout'] ?? null) !== $server['adminApi']['timeout'] || ($openmu['gameServerProbe']['timeout'] ?? null) !== $server['gameServerProbe']['timeout']) {
            throw new \RuntimeException('Runtime timeout configuration is not canonical.');
        }

        $admin = $runtime['admin'] ?? null;
        if (!is_array($admin)) {
            throw new \RuntimeException('Invalid runtime admin configuration.');
        }
        $this->assertExactKeys($admin, ['path', 'tokenHash'], 'runtime.admin');
        if (!is_string($admin['path'] ?? null) || preg_match('#^/admin/[a-f0-9]{32}$#', $admin['path']) !== 1) {
            throw new \RuntimeException('Invalid runtime admin path.');
        }
        if (!is_string($admin['tokenHash'] ?? null) || preg_match('/^[a-f0-9]{64}$/', $admin['tokenHash']) !== 1) {
            throw new \RuntimeException('Invalid runtime admin token hash.');
        }
    }

    private function assertExactKeys(array $value, array $expected, string $path): void
    {
        $actual = array_keys($value);
        sort($actual);
        sort($expected);
        if ($actual !== $expected) {
            throw new \RuntimeException('Unexpected keys in ' . $path . '.');
        }
    }
}
