<?php

declare(strict_types=1);

namespace Ulms\Service;

use Ulms\Core\App;
use Ulms\Core\Config;

/** Health check shared by GET /health and `bin/ulms health` (FR-O03). Reveals nothing but pass or fail. */
final class HealthService
{
    public function __construct(private App $app)
    {
    }

    public function ok(): bool
    {
        try {
            if ($this->app->db->scalar('SELECT 1') !== 1) {
                return false;
            }
        } catch (\Throwable) {
            return false;
        }
        foreach ([Config::path('STORAGE_PATH', 'storage'), Config::path('LOG_PATH', 'storage/logs')] as $dir) {
            if (!is_dir($dir) && !@mkdir($dir, 0700, true)) {
                return false;
            }
            if (!is_writable($dir)) {
                return false;
            }
        }
        return true;
    }
}
