<?php

declare(strict_types=1);

namespace Ulms\Core;

/** An HTTP response. Controllers return one; the kernel adds security headers and sends it. */
final class Response
{
    /** @var array<string,string> */
    public array $headers = [];

    /** When set, send() calls it instead of echoing the body (CSV downloads are written to the client as they are produced and never stored, FR-R07). */
    public ?\Closure $stream = null;

    public function __construct(public string $body = '', public int $status = 200, array $headers = [])
    {
        $this->headers = $headers + ['Content-Type' => 'text/html; charset=UTF-8'];
    }

    public static function html(string $html, int $status = 200): self
    {
        return new self($html, $status);
    }

    /** @param array<string,string> $headers */
    public static function stream(\Closure $writer, array $headers = []): self
    {
        $r = new self('', 200, $headers);
        $r->stream = $writer;
        return $r;
    }

    /** Post/Redirect/Get (HT-03): 303 by default. */
    public static function redirect(string $to, int $status = 303): self
    {
        $r = new self('', $status);
        $r->headers['Location'] = $to;
        return $r;
    }

    /** @param array<string,mixed> $data */
    public static function json(array $data, int $status = 200): self
    {
        return new self((string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $status, ['Content-Type' => 'application/json; charset=UTF-8']);
    }

    public function header(string $name, string $value): self
    {
        $this->headers[$name] = $value;
        return $this;
    }

    public function noStore(): self
    {
        $this->headers['Cache-Control'] = 'no-store';
        $this->headers['Pragma'] = 'no-cache';
        return $this;
    }

    public function send(): void
    {
        if (!headers_sent()) {
            header_remove('X-Powered-By');
            http_response_code($this->status);
            foreach ($this->headers as $k => $v) {
                header($k . ': ' . $v);
            }
        }
        if ($this->stream !== null) {
            ($this->stream)();
            return;
        }
        if ($this->status !== 204 && $this->status !== 304) {
            echo $this->body;
        }
    }
}
