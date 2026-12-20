<?php

namespace App\Domain\Exceptions;

use RuntimeException;

final class SalesFulfilmentRuleViolation extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $httpHint = 409,
        public readonly array $errors = [],
        public readonly string $errorCode = 'SALES_FULFILMENT_RULE_VIOLATION',
    ) { parent::__construct($message); }
}
