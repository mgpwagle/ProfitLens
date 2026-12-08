<?php

namespace Tests\Feature;

use App\Services\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class WorkspaceFileAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_workspace_file_upload_is_private_and_download_is_tenant_scoped(): void
    {
        Storage::fake('private');
        [$tokenA, $workspaceA] = $this->createWorkspace('file-a@example.com');
        [$tokenB, $workspaceB] = $this->createWorkspace('file-b@example.com');

        $upload = $this->withToken($tokenA)->withHeader('X-Workspace-ID', $workspaceA)
            ->postJson('/api/v1/workspace/files', [
                'file' => UploadedFile::fake()->create('purchase-invoice.pdf', 20, 'application/pdf'),
            ])->assertCreated()
            ->assertJsonMissingPath('data.storage_path')
            ->assertJsonStructure(['data' => ['id', 'file_name', 'mime_type', 'file_size_bytes', 'sha256']]);

        $fileId = $upload->json('data.id');
        $path = DB::table('workspace_files')->where('id', $fileId)->value('storage_path');
        Storage::disk('private')->assertExists($path);

        $this->withToken($tokenA)->withHeader('X-Workspace-ID', $workspaceA)
            ->get('/api/v1/workspace/files/'.$fileId)
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->withToken($tokenB)->withHeader('X-Workspace-ID', $workspaceB)
            ->getJson('/api/v1/workspace/files/'.$fileId)
            ->assertNotFound();
    }

    public function test_file_upload_rejects_unsupported_type_and_cross_workspace_business(): void
    {
        Storage::fake('private');
        [$token, $workspace] = $this->createWorkspace('file-c@example.com');
        $otherWorkspace = (string) Str::uuid();
        DB::table('workspaces')->insert([
            'id' => $otherWorkspace, 'name' => 'Other', 'status' => 'ACTIVE',
            'base_currency' => 'INR', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $businessId = (string) Str::uuid();
        DB::table('businesses')->insert([
            'id' => $businessId, 'workspace_id' => $otherWorkspace, 'business_code' => 'OTHER-1',
            'legal_name' => 'Other business', 'timezone_name' => 'Asia/Kolkata',
            'status' => 'ACTIVE', 'created_at' => now(),
        ]);

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson('/api/v1/workspace/files', [
                'file' => UploadedFile::fake()->create('malware.exe', 5, 'application/x-msdownload'),
            ])->assertUnprocessable();

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson('/api/v1/workspace/files', [
                'file' => UploadedFile::fake()->create('invoice.pdf', 5, 'application/pdf'),
                'business_id' => $businessId,
            ])->assertUnprocessable();

        $this->assertDatabaseCount('workspace_files', 0);
    }

    public function test_upload_object_is_removed_when_metadata_or_audit_persistence_fails(): void
    {
        Storage::fake('private');
        [$token, $workspace] = $this->createWorkspace('file-cleanup@example.com');

        $this->mock(AuditLogger::class, function ($mock): void {
            $mock->shouldReceive('record')
                ->once()
                ->andThrow(new RuntimeException('Simulated audit persistence failure.'));
        });

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson('/api/v1/workspace/files', [
                'file' => UploadedFile::fake()->create('invoice.pdf', 20, 'application/pdf'),
            ])->assertStatus(500);

        $this->assertDatabaseCount('workspace_files', 0);
        $this->assertSame([], Storage::disk('private')->allFiles());
    }


    public function test_workspace_roles_and_explicit_business_assignments_are_enforced(): void
    {
        Storage::fake('private');
        [$token, $workspace] = $this->createWorkspace('scoped-member@example.com');
        $userId = DB::table('auth_sessions')->where('token_hash', hash('sha256', $token))->value('user_id');
        $businessId = (string) Str::uuid();
        DB::table('businesses')->insert([
            'id' => $businessId, 'workspace_id' => $workspace, 'business_code' => 'SCOPED-1',
            'legal_name' => 'Scoped Store', 'timezone_name' => 'Asia/Kolkata',
            'status' => 'ACTIVE', 'created_at' => now(),
        ]);

        DB::table('workspace_memberships')->where('workspace_id', $workspace)
            ->where('user_id', $userId)->update(['role_key' => 'VIEWER']);

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson('/api/v1/workspace/files', [
                'file' => UploadedFile::fake()->create('viewer.pdf', 10, 'application/pdf'),
                'business_id' => $businessId,
            ])->assertForbidden();

        DB::table('workspace_memberships')->where('workspace_id', $workspace)
            ->where('user_id', $userId)->update(['role_key' => 'MANAGER']);

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson('/api/v1/workspace/businesses')->assertOk()->assertJsonCount(0, 'data');

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson('/api/v1/workspace/files', [
                'file' => UploadedFile::fake()->create('unassigned.pdf', 10, 'application/pdf'),
                'business_id' => $businessId,
            ])->assertForbidden();

        DB::table('workspace_business_access')->insert([
            'workspace_id' => $workspace, 'user_id' => $userId,
            'business_id' => $businessId, 'created_at' => now(),
        ]);

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson('/api/v1/workspace/businesses')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $businessId);

        $upload = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson('/api/v1/workspace/files', [
                'file' => UploadedFile::fake()->create('assigned.pdf', 10, 'application/pdf'),
                'business_id' => $businessId,
            ])->assertCreated();
        $fileId = $upload->json('data.id');

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->get('/api/v1/workspace/files/'.$fileId)->assertOk();
    }

    /** @return array{string, string} */
    private function createWorkspace(string $email): array
    {
        $this->postJson('/api/v1/auth/register', [
            'email' => $email, 'display_name' => 'File Owner',
            'password' => 'a-very-long-secret-password',
        ])->assertCreated();
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => $email, 'password' => 'a-very-long-secret-password',
        ])->assertOk()->json('data.token');
        $workspaceId = $this->withToken($token)->postJson('/api/v1/workspaces', [
            'name' => 'File Workspace', 'base_currency' => 'INR',
        ])->assertCreated()->json('data.workspace_id');

        return [$token, $workspaceId];
    }
}
