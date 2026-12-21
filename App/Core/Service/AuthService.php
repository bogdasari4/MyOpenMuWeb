<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Service;

use App\Core\Component\Uuid;
use App\Core\Database\Database;
use App\Core\Repository\AccountRepository;
use DateTime;

final class AuthService
{
    use Uuid;

    public function __construct(
        private readonly Database $database,
        private readonly AccountRepository $accounts
    ) {
    }

    public function register(string $loginName, string $password, string $email): bool
    {
        if ($loginName === '' || $password === '' || $email === '') {
            return false;
        }

        try {
            return $this->database->transaction(function () use ($loginName, $password, $email): bool {
                if ($this->accounts->findByLogin($loginName) !== false) {
                    return false;
                }

                $vaultId = $this->uuid_generateV4();
                if ($this->accounts->insertVault($vaultId) !== 1) {
                    throw new \RuntimeException('Vault creation affected an unexpected number of rows.');
                }

                $account = [
                    'id' => $this->uuid_generateV4(),
                    'vault_id' => $vaultId,
                    'login_name' => $loginName,
                    'password_hash' => password_hash($password, PASSWORD_BCRYPT),
                    'security_code' => '',
                    'email' => $email,
                    'language_iso_code' => 'en',
                    'registration_date' => (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s.uP'),
                    'state' => 0,
                    'time_zone' => 0,
                    'vault_password' => '',
                    'is_vault_extended' => 'false',
                    'is_template' => 'false',
                    'is_bot' => 'false',
                    'is_network_observation_active' => 'false',
                    'chat_ban_until' => null,
                ];

                if ($this->accounts->insertAccount($account) !== 1) {
                    throw new \RuntimeException('Account creation affected an unexpected number of rows.');
                }

                return true;
            });
        } catch (\Throwable) {
            return false;
        }
    }

    public function authenticate(string $loginName, string $password): array|false
    {
        if ($loginName === '' || $password === '') {
            return false;
        }

        $user = $this->accounts->findByLogin($loginName);
        if ($user === false || !password_verify($password, (string) $user['password_hash'])) {
            return false;
        }

        $datetime = new DateTime((string) $user['registration_date']);

        return [
            'id' => $user['id'],
            'loginName' => $user['login_name'],
            'email' => $user['email'] ?? null,
            'registrationDate' => $datetime->format('H:i d-m-Y'),
        ];
    }
}
