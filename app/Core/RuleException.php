<?php

declare(strict_types=1);

namespace Ulms\Core;

/**
 * A business rule refused the action (SRS Appendix D). $code is the catalogue key
 * (LOAN_LIMIT, COPY_UNAVAILABLE ...) and $getMessage() is already the translated text.
 * $detail carries the sub-code for codes such as RENEWAL_NOT_ALLOWED (OVERDUE, MAX_RENEWALS ...).
 */
final class RuleException extends \RuntimeException
{
    /** @param array<string,scalar|null> $params */
    public function __construct(public readonly string $ruleCode, public readonly string $detail = '', array $params = [])
    {
        $key = $detail !== '' ? $ruleCode . '.' . $detail : $ruleCode;
        parent::__construct(t($key, $params));
    }
}
