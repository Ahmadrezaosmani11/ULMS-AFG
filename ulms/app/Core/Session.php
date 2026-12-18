<?php

declare(strict_types=1);

namespace Ulms\Core;

/**
 * Server-side session (SEC-05) with flash messages and the CSRF token (SEC-06).
 * The session is started lazily so anonymous catalogue visitors do not create session files.
 */
final class Session
{
    public const COOKIE = 'ULMS_SESSID';
    public const ABSOLUTE_SECONDS = 43200;   // 12 hours after sign-in (FR-A02)

    private bool $started = false;

    public function hasCookie(): bool
    {
        return isset($_COOKIE[self::COOKIE]) && is_string($_COOKIE[self::COOKIE]) && $_COOKIE[self::COOKIE] !== '';
    }

    public function isStarted(): bool
    {
        return $this->started;
    }

    /** Start the session if it is not started yet. Safe to call many times. */
    public function ensure(): void
    {
        if ($this->started) {
            return;
        }
        $path = Config::path('STORAGE_PATH', 'storage') . '/sessions';
        if (!is_dir($path)) {
            @mkdir($path, 0700, true);
        }
        $secure = Config::bool('SESSION_SECURE', Config::isProduction());
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        ini_set('session.gc_maxlifetime', (string) self::ABSOLUTE_SECONDS);
        ini_set('session.sid_length', '48');
        ini_set('session.sid_bits_per_character', '6');
        session_save_path($path);
        session_name(self::COOKIE);
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        $this->started = true;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $this->ensure();
        return $_SESSION[$key] ?? $default;
    }

    public function put(string $key, mixed $value): void
    {
        $this->ensure();
        $_SESSION[$key] = $value;
    }

    public function forget(string $key): void
    {
        $this->ensure();
        unset($_SESSION[$key]);
    }

    /** Read a value and remove it in one step. */
    public function pull(string $key, mixed $default = null): mixed
    {
        $v = $this->get($key, $default);
        $this->forget($key);
        return $v;
    }

    /** One-time message (UI-12). $type is 'ok' (role=status) or 'err' (role=alert). */
    public function flash(string $type, string $message, string $title = ''): void
    {
        $this->ensure();
        $_SESSION['_flash'][] = ['type' => $type, 'message' => $message, 'title' => $title];
    }

    /** @return list<array{type:string,message:string,title:string}> */
    public function pullFlash(): array
    {
        if (!$this->started && !$this->hasCookie()) {
            return [];
        }
        $this->ensure();
        $f = $_SESSION['_flash'] ?? [];
        unset($_SESSION['_flash']);
        return is_array($f) ? $f : [];
    }

    public function csrfToken(): string
    {
        $this->ensure();
        if (!isset($_SESSION['_csrf']) || !is_string($_SESSION['_csrf']) || strlen($_SESSION['_csrf']) !== 64) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['_csrf'];
    }

    public function verifyCsrf(string $given): bool
    {
        if (!$this->started && !$this->hasCookie()) {
            return false;
        }
        $this->ensure();
        $real = $_SESSION['_csrf'] ?? '';
        return is_string($real) && $real !== '' && $given !== '' && hash_equals($real, $given);
    }

    /** Sign in: new session id, remember the user, reset timers (FR-A05). */
    public function login(int $userId, int $nowTs): void
    {
        $this->ensure();
        session_regenerate_id(true);
        $_SESSION['uid'] = $userId;
        $_SESSION['login_at'] = $nowTs;
        $_SESSION['last_seen'] = $nowTs;
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }

    /** New session id for the same user, e.g. after a password change (SEC-05). */
    public function regenerate(): void
    {
        $this->ensure();
        session_regenerate_id(true);
    }

    public function userId(): ?int
    {
        if (!$this->started && !$this->hasCookie()) {
            return null;
        }
        $this->ensure();
        $id = $_SESSION['uid'] ?? null;
        return is_int($id) ? $id : null;
    }

    public function touch(int $nowTs): void
    {
        $this->ensure();
        $_SESSION['last_seen'] = $nowTs;
    }

    /** True when the signed-in session ran past the idle or absolute limit. */
    public function expired(int $nowTs, int $idleMinutes): bool
    {
        $this->ensure();
        if (!isset($_SESSION['uid'])) {
            return false;
        }
        $last = (int) ($_SESSION['last_seen'] ?? 0);
        $login = (int) ($_SESSION['login_at'] ?? 0);
        return ($nowTs - $last) > $idleMinutes * 60 || ($nowTs - $login) > self::ABSOLUTE_SECONDS;
    }

    /** Destroy the session on the server and clear the cookie (FR-A02). */
    public function destroy(): void
    {
        if (!$this->started && !$this->hasCookie()) {
            return;
        }
        $this->ensure();
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
        if (!headers_sent()) {
            $p = session_get_cookie_params();
            setcookie(self::COOKIE, '', [
                'expires' => 1,
                'path' => '/',
                'secure' => (bool) $p['secure'],
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
        $this->started = false;
    }

    /** Start a fresh anonymous session (used after destroy() when a flash message must survive). */
    public function restart(): void
    {
        $this->started = false;
        $this->ensure();
        session_regenerate_id(true);
    }
}
