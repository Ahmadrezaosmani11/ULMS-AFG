<?php

declare(strict_types=1);

namespace Ulms\Core;

/** Immutable view of the HTTP request. The client address comes from REMOTE_ADDR only, unless that is a trusted proxy (SEC-14). */
final class Request
{
    public string $id = '';
    /** @var array<string,string> route parameters filled by the router */
    public array $params = [];
    public string $route = '-';

    /**
     * @param array<string,mixed> $query
     * @param array<string,mixed> $post
     * @param array<string,string> $server
     * @param array<string,string> $cookies
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query,
        public readonly array $post,
        public readonly array $server = [],
        public readonly array $cookies = [],
    ) {
    }

    public static function fromGlobals(): self
    {
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $path = parse_url($uri, PHP_URL_PATH);
        $path = is_string($path) && $path !== '' ? rawurldecode($path) : '/';
        return new self(strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')), $path, $_GET, $_POST, $_SERVER, $_COOKIE);
    }

    public function isPost(): bool
    {
        return $this->method === 'POST';
    }

    public function header(string $name): string
    {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        return (string) ($this->server[$key] ?? '');
    }

    public function ip(): string
    {
        $remote = (string) ($this->server['REMOTE_ADDR'] ?? '0.0.0.0');
        $trusted = array_filter(array_map('trim', explode(',', (string) Config::get('TRUSTED_PROXIES', ''))));
        if ($trusted !== [] && in_array($remote, $trusted, true)) {
            $xff = $this->header('X-Forwarded-For');
            if ($xff !== '') {
                $first = trim(explode(',', $xff)[0]);
                if (filter_var($first, FILTER_VALIDATE_IP) !== false) {
                    return $first;
                }
            }
        }
        return filter_var($remote, FILTER_VALIDATE_IP) !== false ? $remote : '0.0.0.0';
    }

    public function isLoopback(): bool
    {
        $r = (string) ($this->server['REMOTE_ADDR'] ?? '');
        return $r === '127.0.0.1' || $r === '::1';
    }

    public function isHttps(): bool
    {
        return ($this->server['HTTPS'] ?? '') !== '' && ($this->server['HTTPS'] ?? 'off') !== 'off'
            || ($this->isFromTrustedProxy() && strtolower($this->header('X-Forwarded-Proto')) === 'https');
    }

    private function isFromTrustedProxy(): bool
    {
        $trusted = array_filter(array_map('trim', explode(',', (string) Config::get('TRUSTED_PROXIES', ''))));
        return in_array((string) ($this->server['REMOTE_ADDR'] ?? ''), $trusted, true);
    }

    /** String value from the query string (never an array). */
    public function q(string $key, string $default = ''): string
    {
        $v = $this->query[$key] ?? $default;
        return is_string($v) ? $v : $default;
    }

    /** String value from the POST body (never an array). */
    public function p(string $key, string $default = ''): string
    {
        $v = $this->post[$key] ?? $default;
        return is_string($v) ? $v : $default;
    }

    /** List of strings from a POST array field such as roles[]. @return list<string> */
    public function pList(string $key): array
    {
        $v = $this->post[$key] ?? [];
        if (!is_array($v)) {
            return [];
        }
        return array_values(array_filter($v, 'is_string'));
    }

    /** Positive integer route parameter (HT-07 already guaranteed the shape). */
    public function id(string $name = 'id'): int
    {
        return (int) ($this->params[$name] ?? 0);
    }

    public function wantsFragment(): bool
    {
        return $this->q('fragment') === '1';
    }
}
