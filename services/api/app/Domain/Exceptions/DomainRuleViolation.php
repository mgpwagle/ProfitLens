<?php

namespace App\Domain\Exceptions;

use RuntimeException;

final class DomainRuleViolation extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $httpHint = 409,
        public readonly string $errorCode = 'DOMAIN_RULE_VIOLATION',
    ) {
        parent::__construct($message);
    }
}
