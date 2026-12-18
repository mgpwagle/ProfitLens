<?php

namespace Tests\Unit;

use App\Repositories\F10DecisionAssistantRepository;
use Tests\TestCase;

class F10DecisionAssistantRepositoryArchitectureTest extends TestCase
{
    public function test_repository_contains_no_http_abort_or_response_helpers(): void
    {
        $source = file_get_contents((new \ReflectionClass(F10DecisionAssistantRepository::class))->getFileName());

        $this->assertIsString($source);
        $this->assertStringNotContainsString('abort(', $source);
        $this->assertStringNotContainsString('abort_if(', $source);
        $this->assertStringNotContainsString('abort_unless(', $source);
        $this->assertStringNotContainsString('response()->', $source);
        $this->assertStringNotContainsString('Illuminate\\Http', $source);
    }
}
