<?php

declare(strict_types=1);

// Shared bootstrap for the web front controller, the CLI and the test tools.
// No Composer and no external library: a tiny PSR-4 autoloader for the Ulms\ namespace.

define('ULMS_ROOT', dirname(__DIR__));

spl_autoload_register(static function (string $class): void {
    if (strncmp($class, 'Ulms\\', 5) !== 0) {
        return;
    }
    $file = ULMS_ROOT . '/app/' . str_replace('\\', '/', substr($class, 5)) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

require ULMS_ROOT . '/app/helpers.php';

date_default_timezone_set('UTC');           // NFR-21: Kabul time is computed only in Clock
mb_internal_encoding('UTF-8');

\Ulms\Core\Config::load(ULMS_ROOT);
