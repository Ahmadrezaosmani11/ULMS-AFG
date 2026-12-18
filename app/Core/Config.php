<?php

declare(strict_types=1);

namespace Ulms\Core;

/**
 * Environment configuration (SRS 8.6). Real environment variables win over the optional
 * `.env` file in the project root, so hosting panels (Render, Docker) can inject values.
 */
final class Config
{
    /** @var array<string,string> */
    private static array $values = [];

    public static function load(string $root): void
    {
        $file = $root . '/.env';
        $fromFile = [];
        if (is_file($file) && is_readable($file)) {
            foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
                $line = trim($line);
                if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
                    continue;
                }
                [$k, $v] = explode('=', $line, 2);
                $v = trim($v);
                if (strlen($v) >= 2 && ($v[0] === '"' || $v[0] === "'") && $v[-1] === $v[0]) {
                    $v = substr($v, 1, -1);
                }
                $fromFile[trim($k)] = $v;
            }
        }
        self::$values = $fromFile;
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        $env = getenv($key);
        if ($env !== false && $env !== '') {
            return $env;
        }
        return self::$values[$key] ?? $default;
    }

    public static function bool(string $key, bool $default = false): bool
    {
        $v = self::get($key);
        if ($v === null) {
            return $default;
        }
        return in_array(strtolower($v), ['1', 'true', 'yes', 'on'], true);
    }

    public static function set(string $key, string $value): void
    {
        self::$values[$key] = $value;
        putenv($key . '=' . $value);
    }

    public static function isProduction(): bool
    {
        return self::get('APP_ENV', 'production') === 'production';
    }

    public static function path(string $key, string $fallbackRelative): string
    {
        $p = self::get($key);
        if ($p === null || $p === '') {
            $p = ULMS_ROOT . '/' . $fallbackRelative;
        }
        return rtrim($p, '/');
    }
}
