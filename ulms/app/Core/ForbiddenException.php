<?php

declare(strict_types=1);

namespace Ulms\Core;

/** The signed-in user lacks the permission (SEC-10). Services throw it when they re-check a permission. */
final class ForbiddenException extends HttpException
{
    public function __construct(string $message = '')
    {
        parent::__construct(403, $message);
    }
}
