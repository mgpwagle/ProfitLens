<?php

namespace Tests\Feature;

use App\Repositories\F1ObservationsRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class RepositoryTenantScopeTest extends TestCase
{
    use RefreshDatabase;

    public function test_tenant_owned_insert_requires_workspace_and_business_scope(): void
    {
        $repository = app(F1ObservationsRepository::class);

        $this->expectException(InvalidArgumentException::class);
        $repository->insert([
            'id' => '00000000-0000-4000-8000-000000000001',
            'event_type' => 'SALE',
        ]);
    }

    public function test_tenant_owned_upsert_requires_tenant_keys_in_identity(): void
    {
        $repository = app(F1ObservationsRepository::class);

        $this->expectException(InvalidArgumentException::class);
        $repository->upsert(
            ['id' => '00000000-0000-4000-8000-000000000001'],
            ['workspace_id' => '00000000-0000-4000-8000-000000000002']
        );
    }

    public function test_update_cannot_change_the_tenant_of_a_record(): void
    {
        $repository = app(F1ObservationsRepository::class);

        $this->expectException(InvalidArgumentException::class);
        $repository->update(
            [
                'workspace_id' => '00000000-0000-4000-8000-000000000001',
                'business_id' => '00000000-0000-4000-8000-000000000002',
            ],
            ['id' => '00000000-0000-4000-8000-000000000003'],
            ['workspace_id' => '00000000-0000-4000-8000-000000000004']
        );
    }
}
