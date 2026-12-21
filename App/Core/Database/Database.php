<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Database;

use App\Core\Config\ConfigRepository;
use PDO;

final class Database
{
    private ?PDO $pdo = null;
    private readonly ?\Closure $connector;

    public function __construct(
        private readonly ConfigRepository $config,
        ?PDO $pdo = null,
        ?callable $connector = null
    ) {
        $this->pdo = $pdo;
        $this->connector = $connector === null ? null : \Closure::fromCallable($connector);
    }

    public function fetchOne(string $sql, array $params = []): array|false
    {
        $statement = $this->connection()->prepare($sql);
        $statement->execute($params);

        return $statement->fetch(PDO::FETCH_ASSOC);
    }

    public function fetchAll(string $sql, array $params = []): array
    {
        $statement = $this->connection()->prepare($sql);
        $statement->execute($params);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function execute(string $sql, array $params = []): int
    {
        $statement = $this->connection()->prepare($sql);
        $statement->execute($params);

        return $statement->rowCount();
    }

    public function ensureSchema(string $schema): void
    {
        self::assertIdentifier($schema, 'schema');
        $this->execute('CREATE SCHEMA IF NOT EXISTS "' . $schema . '"');
    }

    /** @return list<string> */
    public function baseTablesByPrefix(string $schema, string $prefix): array
    {
        self::assertIdentifier($schema, 'schema');
        self::assertIdentifier($prefix, 'table prefix');
        $rows = $this->fetchAll(
            "SELECT table_name FROM information_schema.tables WHERE table_schema = :schema AND table_type = 'BASE TABLE' AND left(table_name, char_length(:prefix)) = :prefix ORDER BY table_name",
            ['schema' => $schema, 'prefix' => $prefix]
        );

        $tables = [];
        foreach ($rows as $row) {
            $table = $row['table_name'] ?? null;
            if (!is_string($table) || !str_starts_with($table, $prefix)) {
                throw new \RuntimeException('Invalid table name returned by PostgreSQL catalog.');
            }
            self::assertIdentifier($table, 'table');
            $tables[] = $table;
        }
        return $tables;
    }

    /** @param list<string> $tables */
    public function dropTables(string $schema, array $tables): void
    {
        self::assertIdentifier($schema, 'schema');
        if ($tables === []) {
            return;
        }
        $qualified = [];
        foreach ($tables as $table) {
            self::assertIdentifier($table, 'table');
            $qualified[] = '"' . $schema . '"."' . $table . '"';
        }
        $this->execute('DROP TABLE IF EXISTS ' . implode(', ', $qualified));
    }

    public function transaction(callable $operation): mixed
    {
        $pdo = $this->connection();
        if ($pdo->inTransaction()) {
            throw new \LogicException('Nested database transactions are not supported.');
        }

        if (!$pdo->beginTransaction()) {
            throw new \RuntimeException('Unable to start database transaction.');
        }

        try {
            $result = $operation();
            if (!$pdo->commit()) {
                throw new \RuntimeException('Unable to commit database transaction.');
            }

            return $result;
        } catch (\Throwable $throwable) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $throwable;
        }
    }

    /** @param array{host:string,port:int,dbname:string,user:string,password:string} $settings */
    public function testConnection(array $settings): void
    {
        $pdo = $this->connect($settings);
        foreach ([
            'data."Account"',
            'data."ItemStorage"',
            'data."Character"',
            'data."StatAttribute"',
            'guild."Guild"',
            'guild."GuildMember"',
            'config."StatAttributeDefinition"',
            'config."CharacterClass"',
            'config."WarpInfo"',
            'config."ExitGate"',
            'config."GameMapDefinition"',
            'config."GameConfiguration"',
            'config."GameServerDefinition"',
            'config."GameServerEndpoint"',
        ] as $table) {
            try {
                $statement = $pdo->prepare('SELECT 1 FROM ' . $table . ' LIMIT 0');
                if ($statement === false || !$statement->execute()) {
                    throw new \RuntimeException('query failed');
                }
            } catch (\Throwable $throwable) {
                throw new DatabaseProbeException($table, $throwable);
            }
        }
    }

    private static function assertIdentifier(string $identifier, string $label): void
    {
        if (preg_match('/^[A-Za-z][A-Za-z0-9_]{0,62}$/', $identifier) !== 1) {
            throw new \InvalidArgumentException('Invalid PostgreSQL ' . $label . ' identifier: ' . $identifier);
        }
    }

    private function connection(): PDO
    {
        if ($this->pdo !== null) {
            return $this->pdo;
        }

        $runtime = $this->config->get('runtime');
        $database = $runtime['database'] ?? null;
        if (!is_array($database)) {
            throw new \RuntimeException('Runtime database configuration is missing.');
        }

        return $this->pdo = $this->connect($database);
    }

    /** @param array{host:mixed,port:mixed,dbname:mixed,user:mixed,password:mixed} $settings */
    private function connect(array $settings): PDO
    {
        $host = trim((string) ($settings['host'] ?? ''));
        $port = filter_var($settings['port'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
        $dbname = trim((string) ($settings['dbname'] ?? ''));
        $user = trim((string) ($settings['user'] ?? ''));
        $password = $settings['password'] ?? '';
        if ($host === '' || $port === false || $dbname === '' || $user === '' || !is_string($password)) {
            throw new \RuntimeException('Invalid runtime database configuration.');
        }

        $dsn = sprintf('pgsql:host=%s;port=%d;dbname=%s', $host, $port, $dbname);
        if ($this->connector !== null) {
            $pdo = ($this->connector)($dsn, $user, $password);
            if (!$pdo instanceof PDO) {
                throw new \RuntimeException('Database connector must return PDO.');
            }
            return $pdo;
        }

        return new PDO($dsn, $user, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
}
