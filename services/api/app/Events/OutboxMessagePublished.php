<?php

namespace App\Events;

class OutboxMessagePublished
{
    public function __construct(public readonly array $envelope)
    {
    }
}
