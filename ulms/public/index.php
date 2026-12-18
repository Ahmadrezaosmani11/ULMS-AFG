<?php

declare(strict_types=1);

// Front controller. With `php -S`, let the built-in server deliver real static files itself.
if (PHP_SAPI === 'cli-server') {
    $p = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
    $f = __DIR__ . (is_string($p) ? $p : '/');
    if (is_string($p) && $p !== '/' && is_file($f) && !str_ends_with($f, '.php')) {
        return false;
    }
}

require dirname(__DIR__) . '/app/bootstrap.php';

use Ulms\Core\App;
use Ulms\Core\Config;
use Ulms\Core\Kernel;
use Ulms\Core\Request;
use Ulms\Core\Router;

ini_set('display_errors', Config::bool('APP_DEBUG', false) && !Config::isProduction() ? '1' : '0');
ini_set('expose_php', '0');
error_reporting(E_ALL);

set_error_handler(static function (int $no, string $msg, string $file, int $line): bool {
    if (($no & (E_DEPRECATED | E_USER_DEPRECATED)) !== 0) {
        error_log('[ulms] deprecated: ' . $msg . ' at ' . basename($file) . ':' . $line);
        return true;
    }
    throw new ErrorException($msg, 0, $no, $file, $line);
});

try {
    $app = App::boot();
    $router = new Router(require ULMS_ROOT . '/config/routes.php');
    $kernel = new Kernel($app, $router);
    $kernel->handle(Request::fromGlobals())->send();
} catch (Throwable $e) {
    error_log('[ulms] fatal: ' . $e->getMessage() . ' at ' . basename($e->getFile()) . ':' . $e->getLine());
    http_response_code(500);
    header('Content-Type: text/plain; charset=UTF-8');
    echo "Something went wrong on our side.\n";
}
