<?php
/**
 * MyOpenMuWeb
 * Copyright (c) MyOpenMuWeb contributors
 * SPDX-License-Identifier: GPL-3.0-only
 * https://github.com/bogdasari4/MyOpenMuWeb
 */

declare(strict_types=1);

namespace App\Core;

final class SessionManager
{
    public function __construct(
        private readonly string $cookiePath = '/',
        private readonly bool $secureCookies = true
    ) {
    }

    private const CSRF_KEY = '__csrf';
    private const FLASH_KEY = '__flash';
    private const ADMIN_KEY = '__admin';
    private const INSTALL_DATABASE_KEY = '__install_database';
    private const INSTALL_SERVER_API_KEY = '__install_server_api';
    private const INSTALL_RESULT_KEY = '__install_result';

    public function start(): void
    {
        if ($this->isActive()) {
            return;
        }

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => $this->cookiePath,
            'secure' => $this->secureCookies,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        if (!session_start()) {
            throw new \RuntimeException('Unable to start session.');
        }
    }

    public function isActive(): bool
    {
        return session_status() === PHP_SESSION_ACTIVE;
    }

    public function user(): ?array
    {
        $user = $_SESSION['user'] ?? null;
        return is_array($user) ? $user : null;
    }

    public function hasUser(): bool
    {
        return $this->user() !== null;
    }

    public function setUser(array $user, bool $regenerateId = true): void
    {
        $this->start();
        if ($regenerateId && !session_regenerate_id(true)) {
            throw new \RuntimeException('Unable to regenerate session id.');
        }

        $_SESSION['user'] = $user;
    }

    public function selectedCharacter(): ?array
    {
        $character = $_SESSION['character'] ?? null;
        return is_array($character) ? $character : null;
    }

    public function hasSelectedCharacter(): bool
    {
        return $this->selectedCharacter() !== null;
    }

    public function selectCharacter(array $character): void
    {
        $this->start();
        $_SESSION['character'] = $character;
    }

    public function csrfToken(): string
    {
        $this->start();
        $token = $_SESSION[self::CSRF_KEY] ?? null;
        if (!is_string($token) || preg_match('/^[a-f0-9]{64}$/', $token) !== 1) {
            $token = bin2hex(random_bytes(32));
            $_SESSION[self::CSRF_KEY] = $token;
        }

        return $token;
    }

    public function verifyCsrfToken(mixed $token): bool
    {
        $expected = $_SESSION[self::CSRF_KEY] ?? null;
        return is_string($expected) && is_string($token) && hash_equals($expected, $token);
    }

    public function authenticateAdmin(): void
    {
        $this->start();
        if (!session_regenerate_id(true)) {
            throw new \RuntimeException('Unable to regenerate session id.');
        }
        $_SESSION[self::ADMIN_KEY] = true;
    }

    public function isAdminAuthenticated(): bool
    {
        return ($_SESSION[self::ADMIN_KEY] ?? false) === true;
    }

    public function deauthenticateAdmin(): void
    {
        $this->start();
        unset($_SESSION[self::ADMIN_KEY]);
        if (!session_regenerate_id(true)) {
            throw new \RuntimeException('Unable to regenerate session id.');
        }
    }

    public function setInstallationDatabase(array $database): void
    {
        $this->start();
        $_SESSION[self::INSTALL_DATABASE_KEY] = $database;
    }

    public function installationDatabase(): ?array
    {
        $database = $_SESSION[self::INSTALL_DATABASE_KEY] ?? null;
        return is_array($database) ? $database : null;
    }

    public function clearInstallationDatabase(): void
    {
        unset($_SESSION[self::INSTALL_DATABASE_KEY]);
    }

    public function setInstallationServerApi(array $server): void
    {
        $this->start();
        $_SESSION[self::INSTALL_SERVER_API_KEY] = $server;
    }

    public function installationServerApi(): ?array
    {
        $server = $_SESSION[self::INSTALL_SERVER_API_KEY] ?? null;
        return is_array($server) ? $server : null;
    }

    public function clearInstallationServerApi(): void
    {
        unset($_SESSION[self::INSTALL_SERVER_API_KEY]);
    }

    public function clearInstallationDraft(): void
    {
        unset($_SESSION[self::INSTALL_DATABASE_KEY], $_SESSION[self::INSTALL_SERVER_API_KEY]);
    }

    public function setInstallationResult(string $adminPath, string $token): void
    {
        $this->start();
        $_SESSION[self::INSTALL_RESULT_KEY] = ['adminPath' => $adminPath, 'token' => $token];
    }

    public function hasInstallationResult(): bool
    {
        $result = $_SESSION[self::INSTALL_RESULT_KEY] ?? null;
        return is_array($result) && is_string($result['adminPath'] ?? null) && is_string($result['token'] ?? null);
    }

    /** @return array{adminPath:string,token:string}|null */
    public function consumeInstallationResult(): ?array
    {
        $result = $_SESSION[self::INSTALL_RESULT_KEY] ?? null;
        unset($_SESSION[self::INSTALL_RESULT_KEY]);
        if (!is_array($result) || !is_string($result['adminPath'] ?? null) || !is_string($result['token'] ?? null)) {
            return null;
        }
        return ['adminPath' => $result['adminPath'], 'token' => $result['token']];
    }

    public function flash(int $code, string $type): void
    {
        $this->start();
        $_SESSION[self::FLASH_KEY][] = ['code' => $code, 'type' => $type];
    }

    /** @return list<array{code:int,type:string}> */
    public function consumeFlashes(): array
    {
        $this->start();
        $flashes = $_SESSION[self::FLASH_KEY] ?? [];
        unset($_SESSION[self::FLASH_KEY]);

        if (!is_array($flashes)) {
            return [];
        }

        $result = [];
        foreach ($flashes as $flash) {
            if (is_array($flash) && is_int($flash['code'] ?? null) && is_string($flash['type'] ?? null)) {
                $result[] = ['code' => $flash['code'], 'type' => $flash['type']];
            }
        }
        return $result;
    }

    public function destroy(): bool
    {
        $_SESSION = [];
        if (!$this->isActive()) {
            return true;
        }

        $destroyed = session_destroy();
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_id('');
        }

        return $destroyed;
    }
}
