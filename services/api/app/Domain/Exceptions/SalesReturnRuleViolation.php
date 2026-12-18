<?php

namespace App\Domain\Exceptions;

use RuntimeException;

final class SalesReturnRuleViolation extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $httpHint = 409,
        public readonly array $errors = [],
        public readonly string $errorCode = 'SALES_RETURN_RULE_VIOLATION',
    ) {
        parent::__construct($message);
    }
}
