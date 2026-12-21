<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core\Service;

use App\Core\Database\Database;
use App\Core\Repository\AccountRepository;

final class AccountService
{
    public function __construct(
        private readonly Database $database,
        private readonly AccountRepository $accounts
    ) {
    }

    public function characters(string $accountId): array
    {
        return $this->accounts->characters($accountId);
    }

    public function selectCharacter(string $accountId, string $name): array|false
    {
        return $this->accounts->characterByName($accountId, $name);
    }

    public function changePassword(string $accountId, string $currentPassword, string $newPassword): bool
    {
        if ($currentPassword === '' || $newPassword === '') {
            return false;
        }

        try {
            return $this->database->transaction(function () use ($accountId, $currentPassword, $newPassword): bool {
                $hash = $this->accounts->passwordHash($accountId, true);
                if ($hash === null || !password_verify($currentPassword, $hash)) {
                    return false;
                }

                return $this->accounts->updatePassword(
                    $accountId,
                    password_hash($newPassword, PASSWORD_BCRYPT)
                ) === 1;
            });
        } catch (\Throwable) {
            return false;
        }
    }
}
