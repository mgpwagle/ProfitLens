<?php

namespace App\Domain\Exceptions;

use RuntimeException;

final class PlatformBusinessRuleViolation extends RuntimeException
{
    public function __construct(
        public readonly string $field,
        string $message
    ) {
        parent::__construct($message);
    }
}
