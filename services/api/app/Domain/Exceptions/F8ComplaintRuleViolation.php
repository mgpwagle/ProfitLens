<?php
namespace App\Domain\Exceptions;
use RuntimeException;
final class F8ComplaintRuleViolation extends RuntimeException
{
    public function __construct(public readonly string $errorCode,string $message,public readonly int $httpHint=422)
    { parent::__construct($message); }
}
