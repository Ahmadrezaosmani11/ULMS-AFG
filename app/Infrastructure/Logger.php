<?php

declare(strict_types=1);

namespace Ulms\Infrastructure;

use Ulms\Core\Config;

/**
 * One JSON line per event in LOG_PATH (FR-O07). Never receives passwords, CSRF tokens,
 * session ids or cookies: callers pass only safe context and this class drops risky keys.
 */
final class Logger
{
    private const FORBIDDEN = ['password', 'current_password', 'new_password', 'confirm_password', 'token', 'csrf', '_csrf', 'cookie', 'session', 'sessid', 'secret'];

    public string $requestId = '-';
    public ?int $userId = null;
    public string $route = '-';
    public int $status = 0;

    public function info(string $message, array $context = []): void
    {
        $this->write('info', $message, $context);
    }

    public function warning(string $message, array $context = []): void
    {
        $this->write('warning', $message, $context);
    }

    public function error(string $message, array $context = []): void
    {
        $this->write('error', $message, $context);
    }

    /** @param array<string,mixed> $context */
    private function write(string $level, string $message, array $context): void
    {
        $line = [
            'time' => gmdate('Y-m-d\TH:i:s\Z'),
            'level' => $level,
            'request_id' => $this->requestId,
            'user_id' => $this->userId,
            'route' => $this->route,
            'status' => $this->status,
            'message' => $message,
        ];
        foreach ($context as $k => $v) {
            $lk = strtolower((string) $k);
            foreach (self::FORBIDDEN as $bad) {
                if (str_contains($lk, $bad)) {
                    continue 2;
                }
            }
            $line[$k] = is_scalar($v) || $v === null ? $v : json_encode($v, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        }
        $dir = Config::path('LOG_PATH', 'storage/logs');
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        $json = json_encode($line, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
        if (@file_put_contents($dir . '/app-' . gmdate('Y-m-d') . '.log', $json . "\n", FILE_APPEND | LOCK_EX) === false) {
            error_log($json);   // last resort: the web server error log
        }
    }
}
