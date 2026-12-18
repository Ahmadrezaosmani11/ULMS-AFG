<?php

declare(strict_types=1);

namespace Ulms\Core;

/** Stops the request with an HTTP status (403, 404, 405, 415, 419 ...). Rendered as a friendly error page. */
class HttpException extends \RuntimeException
{
    /** @param array<string,string> $headers */
    public function __construct(public readonly int $status, string $message = '', public readonly array $headers = [])
    {
        parent::__construct($message, $status);
    }
}
