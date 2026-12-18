<?php

declare(strict_types=1);

namespace Ulms\Service;

use Ulms\Core\App;
use Ulms\Core\ValidationException;
use Ulms\Domain\Actor;
use Ulms\Infrastructure\Password;
use Ulms\Repository\UserRepository;

/** Sign-in with lockout (FR-A01..A06, SEC-03, SEC-04), sign-out and own-password change (FR-A07, FR-A08). */
final class AuthService
{
    private const WINDOW_SECONDS = 900;      // 15 minutes
    private const EMAIL_LIMIT = 5;
    private const IP_LIMIT = 20;

    public const RESULT_OK = 'ok';
    public const RESULT_FAILED = 'failed';
    public const RESULT_LOCKED = 'locked';

    private UserRepository $users;
    private AuditService $audit;

    public function __construct(private App $app)
    {
        $this->users = $app->make(UserRepository::class);
        $this->audit = $app->make(AuditService::class);
    }

    /**
     * Try to sign in. On success the session is created (new id) and the user id is returned.
     * @return array{result:string,userId:?int}
     */
    public function login(string $email, string $password, string $ip): array
    {
        $email = mb_strtolower(trim($email));
        $db = $this->app->db;
        $clock = $this->app->clock;

        if ($this->isLocked($email, $ip)) {
            $this->app->log->warning('Sign-in blocked by lockout', ['ip' => $ip]);
            return ['result' => self::RESULT_LOCKED, 'userId' => null];
        }

        $user = $email !== '' && mb_strlen($email) <= 254 ? $this->users->findByEmail($email) : null;
        $ok = false;
        if ($user !== null) {
            $ok = Password::verify($password, (string) $user['password_hash']) && (bool) $user['is_active'];
        } else {
            Password::verifyDummy($password);   // same work as a real check (FR-A06)
        }

        $stamp = $clock->stamp();
        $logEmail = mb_substr($email, 0, 254);
        $db->tx(function () use ($ok, $user, $logEmail, $ip, $stamp, $password): void {
            $db = $this->app->db;
            $db->exec(
                'INSERT INTO login_attempts (email, ip_address, succeeded, attempted_at) VALUES (:e, :ip, :s, :t)',
                ['e' => $logEmail, 'ip' => $ip, 's' => $ok, 't' => $stamp]
            );
            if ($ok && $user !== null) {
                $uid = (int) $user['id'];
                $this->users->touchLogin($uid, $stamp);
                if (Password::needsRehash((string) $user['password_hash'])) {
                    $this->users->rehash($uid, Password::hash($password));
                }
                $roles = $this->users->roleCodes($uid);
                $actor = new Actor(Actor::USER, $uid, (string) $user['email'], (string) $user['full_name'], $roles);
                $this->audit->record($actor, 'LOGIN_SUCCESS', 'Signed in', ['entity' => 'user', 'id' => $uid]);
            } else {
                $this->audit->record(Actor::anonymous(), 'LOGIN_FAILURE', 'Sign-in failed for ' . $logEmail, [
                    'success' => false,
                    'details' => ['email' => $logEmail, 'ip' => $ip],
                ]);
            }
        });

        if (!$ok || $user === null) {
            return ['result' => self::RESULT_FAILED, 'userId' => null];
        }
        $uid = (int) $user['id'];
        $this->app->session->login($uid, $clock->now()->getTimestamp());
        return ['result' => self::RESULT_OK, 'userId' => $uid];
    }

    /**
     * Locked when 5 failures for this email from this address fall inside 15 minutes and fewer than
     * 15 minutes have passed since the 5th (FR-A04), or when this address made 20 failures in 15 minutes (SEC-03).
     * A success resets the count; attempts made while locked are not stored, so they never extend the lock.
     */
    public function isLocked(string $email, string $ip): bool
    {
        $db = $this->app->db;
        $now = $this->app->clock->now();
        $since = $now->modify('-30 minutes')->format('Y-m-d H:i:sP');

        $lastOk = $db->scalar(
            'SELECT max(attempted_at) FROM login_attempts WHERE email = :e AND ip_address = :ip AND succeeded',
            ['e' => $email, 'ip' => $ip]
        );
        $rows = $db->all(
            'SELECT attempted_at FROM login_attempts
             WHERE email = :e AND ip_address = :ip AND NOT succeeded AND attempted_at > :since
               AND (:ok::timestamptz IS NULL OR attempted_at > :ok2::timestamptz)
             ORDER BY attempted_at',
            ['e' => $email, 'ip' => $ip, 'since' => $since, 'ok' => $lastOk, 'ok2' => $lastOk]
        );
        $times = array_map(static fn (array $r): int => (new \DateTimeImmutable((string) $r['attempted_at']))->getTimestamp(), $rows);
        $nowTs = $now->getTimestamp();
        for ($i = self::EMAIL_LIMIT - 1; $i < count($times); $i++) {
            if ($times[$i] - $times[$i - (self::EMAIL_LIMIT - 1)] <= self::WINDOW_SECONDS && $nowTs < $times[$i] + self::WINDOW_SECONDS) {
                return true;
            }
        }

        $ipFailures = (int) $db->scalar(
            'SELECT count(*) FROM login_attempts WHERE ip_address = :ip AND NOT succeeded AND attempted_at > :t',
            ['ip' => $ip, 't' => $now->modify('-15 minutes')->format('Y-m-d H:i:sP')]
        );
        return $ipFailures >= self::IP_LIMIT;
    }

    /** Sign out: audit, then destroy the session on the server (FR-A02). */
    public function logout(Actor $actor): void
    {
        if ($actor->isUser()) {
            $this->audit->record($actor, 'LOGOUT', 'Signed out', ['entity' => 'user', 'id' => (int) $actor->userId]);
        }
        $this->app->session->destroy();
    }

    /**
     * Change the signed-in user's own password (FR-A07, FR-A08). Clears must_change_password and
     * starts a new session id.
     * @throws ValidationException
     */
    public function changeOwnPassword(Actor $actor, string $current, string $new, string $confirm): void
    {
        $actor->require('password.change_own');
        $user = $this->users->findById((int) $actor->userId);
        if ($user === null) {
            throw new ValidationException(['current_password' => t('Current password is incorrect.')]);
        }
        $errors = [];
        if ($current === '' || !Password::verify($current, (string) $user['password_hash'])) {
            $errors['current_password'] = t('Current password is incorrect.');
        }
        $problem = Password::problem($new, (string) $user['email'], (string) $user['password_hash']);
        if ($problem !== null) {
            $errors['new_password'] = $problem;
        } elseif ($confirm !== $new) {
            $errors['confirm_password'] = t('The two passwords do not match.');
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $hash = Password::hash($new);
        $this->app->db->tx(function () use ($actor, $hash): void {
            $this->users->setPassword((int) $actor->userId, $hash, false);
            $this->audit->record($actor, 'PASSWORD_CHANGE', 'Password changed', ['entity' => 'user', 'id' => (int) $actor->userId]);
        });
        $this->app->session->regenerate();
    }
}
