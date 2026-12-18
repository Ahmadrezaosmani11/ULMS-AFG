<?php

declare(strict_types=1);

namespace Ulms\Infrastructure;

/** Password hashing, policy and temporary passwords (SEC-01, SEC-02, FR-A07, FR-A09, SEC-20). */
final class Password
{
    public const OPTIONS = ['memory_cost' => 65536, 'time_cost' => 4, 'threads' => 1];

    /** Same-cost hash used to equalise timing for unknown emails (FR-A06). It matches no real password. */
    private const DUMMY_HASH = '$argon2id$v=19$m=65536,t=4,p=1$aUl5bEVRT3BVbXJIMXEzbw$DYTJP4VGFcJRPHldRIQW5YO1WyMtfbOrTTQiPPBFaAs';

    /** No 0/O, 1/l/I look-alikes. */
    private const LETTERS = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';
    private const DIGITS = '23456789';

    public static function hash(string $plain): string
    {
        return password_hash($plain, PASSWORD_ARGON2ID, self::OPTIONS);
    }

    public static function verify(string $plain, string $hash): bool
    {
        return password_verify($plain, $hash);
    }

    /** Burn the same time as a real check, for accounts that do not exist. */
    public static function verifyDummy(string $plain): void
    {
        password_verify($plain, self::DUMMY_HASH);
    }

    public static function needsRehash(string $hash): bool
    {
        return password_needs_rehash($hash, PASSWORD_ARGON2ID, self::OPTIONS);
    }

    /** Exactly 8 characters, at least one letter and one digit, made with random_int (FR-A09). */
    public static function temporary(): string
    {
        $all = self::LETTERS . self::DIGITS;
        $chars = [
            self::LETTERS[random_int(0, strlen(self::LETTERS) - 1)],
            self::DIGITS[random_int(0, strlen(self::DIGITS) - 1)],
        ];
        for ($i = 2; $i < 8; $i++) {
            $chars[] = $all[random_int(0, strlen($all) - 1)];
        }
        for ($i = count($chars) - 1; $i > 0; $i--) {      // Fisher-Yates with random_int
            $j = random_int(0, $i);
            [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
        }
        return implode('', $chars);
    }

    /**
     * Policy for a new password (FR-A07): 8 to 128 characters, not the email, not common,
     * different from the current one. Returns the first problem as a message, or null when fine.
     */
    public static function problem(string $new, string $email, ?string $currentHash = null): ?string
    {
        $len = mb_strlen($new);
        if ($len < 8) {
            return t('Password must be at least 8 characters.');
        }
        if ($len > 128) {
            return t('Password must be at most 128 characters.');
        }
        if (mb_strtolower($new) === mb_strtolower($email)) {
            return t('Password must not be your email address.');
        }
        if (self::isCommon($new)) {
            return t('This password is too common. Choose another one.');
        }
        if ($currentHash !== null && password_verify($new, $currentHash)) {
            return t('The new password must be different from the current one.');
        }
        return null;
    }

    public static function isCommon(string $plain): bool
    {
        static $set = null;
        if ($set === null) {
            $set = [];
            $file = ULMS_ROOT . '/config/common_passwords.txt';
            if (is_file($file)) {
                foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
                    $set[mb_strtolower(trim($line))] = true;
                }
            }
        }
        return isset($set[mb_strtolower($plain)]);
    }
}
