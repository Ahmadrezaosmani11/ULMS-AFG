<?php

declare(strict_types=1);

namespace Ulms\Core;

/** Input failed validation. $errors maps field name => message; '_' is a form-level message. */
final class ValidationException extends \RuntimeException
{
    /** @param array<string,string> $errors */
    public function __construct(public readonly array $errors, string $summary = 'Please correct the highlighted fields.')
    {
        parent::__construct($summary);
    }
}
