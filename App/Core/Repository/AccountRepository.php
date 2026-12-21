<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Repository;

use App\Core\Database\Database;

final class AccountRepository
{
    public function __construct(private readonly Database $database)
    {
    }

    public function findByLogin(string $loginName): array|false
    {
        return $this->database->fetchOne(
            'SELECT "Id" AS id, "LoginName" AS login_name, "PasswordHash" AS password_hash, "EMail" AS email, "RegistrationDate" AS registration_date
             FROM data."Account" WHERE "LoginName" = :login_name',
            ['login_name' => $loginName]
        );
    }

    public function insertVault(string $id): int
    {
        return $this->database->execute(
            'INSERT INTO data."ItemStorage" ("Id", "Money") VALUES (:id, :money)',
            ['id' => $id, 'money' => 0]
        );
    }

    public function insertAccount(array $account): int
    {
        return $this->database->execute(
            'INSERT INTO data."Account" ("Id", "VaultId", "LoginName", "PasswordHash", "SecurityCode", "EMail", "LanguageIsoCode", "RegistrationDate", "State", "TimeZone", "VaultPassword", "IsVaultExtended", "IsTemplate", "IsBot", "IsNetworkObservationActive", "ChatBanUntil")
             VALUES (:id, :vault_id, :login_name, :password_hash, :security_code, :email, :language_iso_code, :registration_date, :state, :time_zone, :vault_password, :is_vault_extended, :is_template, :is_bot, :is_network_observation_active, :chat_ban_until)',
            $account
        );
    }

    public function loginName(string $accountId): ?string
    {
        $row = $this->database->fetchOne(
            'SELECT "LoginName" AS login_name FROM data."Account" WHERE "Id" = :account_id',
            ['account_id' => $accountId]
        );

        return $row === false ? null : (string) $row['login_name'];
    }

    public function passwordHash(string $accountId, bool $forUpdate = false): ?string
    {
        $sql = 'SELECT "PasswordHash" AS password_hash FROM data."Account" WHERE "Id" = :account_id';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }

        $row = $this->database->fetchOne($sql, ['account_id' => $accountId]);

        return $row === false ? null : (string) $row['password_hash'];
    }

    public function updatePassword(string $accountId, string $passwordHash): int
    {
        return $this->database->execute(
            'UPDATE data."Account" SET "PasswordHash" = :password_hash WHERE "Id" = :account_id',
            ['password_hash' => $passwordHash, 'account_id' => $accountId]
        );
    }

    public function characters(string $accountId): array
    {
        return $this->database->fetchAll(
            'SELECT "Id" AS id, "Name" AS name FROM data."Character" WHERE "AccountId" = :account_id',
            ['account_id' => $accountId]
        );
    }

    public function characterByName(string $accountId, string $name): array|false
    {
        return $this->database->fetchOne(
            'SELECT "Id" AS id, "Name" AS name FROM data."Character" WHERE "AccountId" = :account_id AND "Name" = :name',
            ['account_id' => $accountId, 'name' => $name]
        );
    }
}
