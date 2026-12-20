<?php

namespace App\Domain\Exceptions;

use RuntimeException;

final class GoodsReceiptRuleViolation extends RuntimeException
{
    public function __construct(string $message, public readonly int $httpHint=422, public readonly array $errors=[], public readonly string $errorCode='GOODS_RECEIPT_RULE_VIOLATION') { parent::__construct($message); }
}
