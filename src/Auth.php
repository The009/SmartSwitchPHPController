<?php

declare(strict_types=1);

namespace SmartSwitch;

use SmartSwitch\Storage\Config;

/**
 * Simple password authentication and CSRF protection for the web interface.
 */
final class Auth
{
    private const string SESSION_AUTH = 'sspc_authenticated';
    private const string SESSION_CSRF = 'sspc_csrf';
    private const string SESSION_FAILS = 'sspc_login_fails';
    private const string SESSION_LOCK_UNTIL = 'sspc_lock_until';

    public function __construct(private readonly Config $config)
    {
    }

    public function startSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['SERVER_PORT'] ?? null) === '443');

        session_name('SSPCSESSID');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    public function isRequired(): bool
    {
        return $this->config->authEnabled();
    }

    public function isAuthenticated(): bool
    {
        if (!$this->isRequired()) {
            return true;
        }
        $this->startSession();
        return !empty($_SESSION[self::SESSION_AUTH]);
    }

    public function csrfToken(): string
    {
        $this->startSession();
        if (empty($_SESSION[self::SESSION_CSRF]) || !is_string($_SESSION[self::SESSION_CSRF])) {
            $_SESSION[self::SESSION_CSRF] = bin2hex(random_bytes(32));
        }
        return $_SESSION[self::SESSION_CSRF];
    }

    public function verifyCsrf(?string $token): bool
    {
        if ($token === null || $token === '') {
            return false;
        }
        return hash_equals($this->csrfToken(), $token);
    }

    /**
     * @throws \RuntimeException on rate limit or bad password
     */
    public function login(string $password): void
    {
        $this->startSession();
        $now = time();
        $lockUntil = (int) ($_SESSION[self::SESSION_LOCK_UNTIL] ?? 0);
        if ($lockUntil > $now) {
            $wait = $lockUntil - $now;
            throw new \RuntimeException("Too many failed attempts. Try again in {$wait} seconds.");
        }

        if (!$this->isRequired()) {
            $_SESSION[self::SESSION_AUTH] = true;
            return;
        }

        $hash = $this->config->passwordHash();
        if ($hash === '' || !password_verify($password, $hash)) {
            $fails = ((int) ($_SESSION[self::SESSION_FAILS] ?? 0)) + 1;
            $_SESSION[self::SESSION_FAILS] = $fails;
            if ($fails >= 5) {
                $_SESSION[self::SESSION_LOCK_UNTIL] = $now + 30;
                $_SESSION[self::SESSION_FAILS] = 0;
            }
            throw new \RuntimeException('Incorrect password.');
        }

        if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
            $this->config->save(['passwordHash' => password_hash($password, PASSWORD_DEFAULT)]);
        }

        session_regenerate_id(true);
        $_SESSION[self::SESSION_AUTH] = true;
        $_SESSION[self::SESSION_FAILS] = 0;
        $_SESSION[self::SESSION_LOCK_UNTIL] = 0;
    }

    public function logout(): void
    {
        $this->startSession();
        $_SESSION[self::SESSION_AUTH] = false;
        session_regenerate_id(true);
    }

    /**
     * Enables or updates the web UI password.
     */
    public function setPassword(string $newPassword, ?string $currentPassword = null): void
    {
        if (strlen($newPassword) < 6) {
            throw new \InvalidArgumentException('Password must be at least 6 characters.');
        }
        if ($this->isRequired()) {
            if ($currentPassword === null || !password_verify($currentPassword, $this->config->passwordHash())) {
                throw new \InvalidArgumentException('Current password is incorrect.');
            }
        }
        $this->config->save([
            'authEnabled' => true,
            'passwordHash' => password_hash($newPassword, PASSWORD_DEFAULT),
        ]);
        $this->startSession();
        $_SESSION[self::SESSION_AUTH] = true;
    }

    public function disableAuth(string $currentPassword): void
    {
        if (!$this->isRequired()) {
            return;
        }
        if (!password_verify($currentPassword, $this->config->passwordHash())) {
            throw new \InvalidArgumentException('Current password is incorrect.');
        }
        $this->config->save([
            'authEnabled' => false,
            'passwordHash' => '',
        ]);
    }
}
