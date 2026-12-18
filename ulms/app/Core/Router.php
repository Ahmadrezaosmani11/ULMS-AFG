<?php

declare(strict_types=1);

namespace Ulms\Core;

/**
 * Matches a request against config/routes.php.
 * Each route is [methods, pattern, 'Controller@method', permission].
 * permission is a permission code, or 'guest' (open to everyone), 'auth' (any signed-in user)
 * or 'loopback' (only from 127.0.0.1 / ::1). A path with no route is a 404 (SEC-10: deny by default).
 */
final class Router
{
    /** Placeholder shapes. {id} follows HT-07. */
    private const TOKENS = [
        'id' => '[1-9][0-9]{0,18}',
        'type' => 'authors|publishers|categories|shelves',
        'name' => 'overdue|loans-by-month|popular-books|lost-books',
        'token' => '[a-f0-9]{32}',
    ];

    /** @var list<array{0:list<string>,1:string,2:string,3:string}> */
    private array $routes = [];

    /** @param list<array{0:string|list<string>,1:string,2:string,3:string}> $routes */
    public function __construct(array $routes)
    {
        foreach ($routes as [$methods, $pattern, $handler, $perm]) {
            $this->routes[] = [(array) $methods, $pattern, $handler, $perm];
        }
    }

    /** @return array{handler:string,perm:string,params:array<string,string>,pattern:string} */
    public function match(string $method, string $path): array
    {
        $allowed = [];
        foreach ($this->routes as [$methods, $pattern, $handler, $perm]) {
            $re = '#^' . preg_replace_callback('/\{(\w+)\}/', static function (array $m): string {
                $re = self::TOKENS[$m[1]] ?? '[^/]+';
                return '(?P<' . $m[1] . '>' . $re . ')';
            }, str_replace('.', '\.', $pattern)) . '$#D';
            if (preg_match($re, $path, $mm) !== 1) {
                continue;
            }
            if (!in_array($method, $methods, true) && !($method === 'HEAD' && in_array('GET', $methods, true))) {
                $allowed = array_merge($allowed, $methods);
                continue;
            }
            $params = [];
            foreach ($mm as $k => $v) {
                if (is_string($k)) {
                    $params[$k] = (string) $v;
                }
            }
            return ['handler' => $handler, 'perm' => $perm, 'params' => $params, 'pattern' => $pattern];
        }
        if ($allowed !== []) {
            throw new HttpException(405, '', ['Allow' => implode(', ', array_unique($allowed))]);
        }
        throw new NotFoundException();
    }

    /** @return list<array{0:list<string>,1:string,2:string,3:string}> */
    public function all(): array
    {
        return $this->routes;
    }
}
