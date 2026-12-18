<?php

declare(strict_types=1);

namespace Ulms\Core;

/** The record does not exist, or the member is not allowed to know it exists (SRS 3.2). */
final class NotFoundException extends HttpException
{
    public function __construct(string $message = '')
    {
        parent::__construct(404, $message);
    }
}
