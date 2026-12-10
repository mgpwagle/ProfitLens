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


    public function test_legacy_xls_spreadsheet_upload_is_accepted(): void
    {
        Storage::fake('private');
        [$token, $workspace] = $this->createWorkspace('legacy-xls@example.com');

        $response = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson('/api/v1/workspace/files', [
                'file' => UploadedFile::fake()->create('legacy-stock.xls', 10, 'application/vnd.ms-excel'),
            ])->assertCreated();

        $fileId = $response->json('data.id');
        $record = DB::table('workspace_files')->where('id', $fileId)->first();
        $this->assertSame('xls', pathinfo($record->storage_path, PATHINFO_EXTENSION));
        Storage::disk('private')->assertExists($record->storage_path);
    }


    public function test_workspace_file_list_is_scoped_and_never_exposes_storage_paths(): void
    {
        Storage::fake('private');
        [$ownerToken, $ownerWorkspace] = $this->createWorkspace('file-list-owner@example.com');
        [$otherToken, $otherWorkspace] = $this->createWorkspace('file-list-other@example.com');

        $upload = $this->withToken($ownerToken)->withHeader('X-Workspace-ID', $ownerWorkspace)
            ->postJson('/api/v1/workspace/files', [
                'file' => UploadedFile::fake()->create('monthly-report.csv', 10, 'text/csv'),
            ])->assertCreated();
        $fileId = $upload->json('data.id');

        $this->withToken($ownerToken)->withHeader('X-Workspace-ID', $ownerWorkspace)
            ->getJson('/api/v1/workspace/files')
            ->assertOk()
            ->assertJsonPath('data.0.id', $fileId)
            ->assertJsonMissingPath('data.0.storage_path')
            ->assertJsonMissingPath('data.0.storage_disk');

        $this->withToken($otherToken)->withHeader('X-Workspace-ID', $otherWorkspace)
            ->getJson('/api/v1/workspace/files')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_csv_preview_is_tenant_scoped_and_never_posts_records(): void
    {
        Storage::fake('private');
        [$tokenA, $workspaceA] = $this->createWorkspace('csv-preview-a@example.com');
        [$tokenB, $workspaceB] = $this->createWorkspace('csv-preview-b@example.com');

        $csvFile = UploadedFile::fake()->create('stock.csv', 10, 'text/csv');
        file_put_contents($csvFile->getPathname(), "SKU,Quantity,Unit\nA-1,5,pcs\nB-2,3,box\n");
        $upload = $this->withToken($tokenA)->withHeader('X-Workspace-ID', $workspaceA)
            ->postJson('/api/v1/workspace/files', ['file' => $csvFile])
            ->assertCreated();
        $fileId = $upload->json('data.id');
        $fileCountBeforePreview = DB::table('workspace_files')->count();

        $this->withToken($tokenA)->withHeader('X-Workspace-ID', $workspaceA)
            ->getJson('/api/v1/workspace/files/'.$fileId.'/csv-preview')
            ->assertOk()
            ->assertJsonPath('data.preview_only', true)
            ->assertJsonPath('data.posting_enabled', false)
            ->assertJsonPath('data.columns.0', 'SKU')
            ->assertJsonPath('data.rows.0.values.Quantity', '5')
            ->assertJsonPath('data.rows.1.values.Unit', 'box');

        $this->withToken($tokenB)->withHeader('X-Workspace-ID', $workspaceB)
            ->getJson('/api/v1/workspace/files/'.$fileId.'/csv-preview')
            ->assertNotFound();

        $this->assertSame($fileCountBeforePreview, DB::table('workspace_files')->count());
    }

    public function test_csv_preview_rejects_duplicate_headers(): void
    {
        Storage::fake('private');
        [$token, $workspace] = $this->createWorkspace('csv-preview-invalid@example.com');
        $csvFile = UploadedFile::fake()->create('duplicate.csv', 10, 'text/csv');
        file_put_contents($csvFile->getPathname(), "SKU,sku\nA-1,A-2\n");
        $upload = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson('/api/v1/workspace/files', ['file' => $csvFile])
            ->assertCreated();

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson('/api/v1/workspace/files/'.$upload->json('data.id').'/csv-preview')
            ->assertUnprocessable();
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


    public function test_infected_upload_is_quarantined_and_never_downloadable(): void
    {
        Storage::fake('private');
        [$token, $workspace] = $this->createWorkspace('infected-file@example.com');
        $this->mock(\App\Services\FileSafetyScanner::class, function ($mock): void {
            $mock->shouldReceive('scan')->once()->andReturn(\App\Services\FileSafetyScanner::INFECTED);
        });

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson('/api/v1/workspace/files', [
                'file' => UploadedFile::fake()->create('infected.pdf', 10, 'application/pdf'),
            ])->assertStatus(422)->assertJsonPath('error.code', 'FILE_QUARANTINED');

        $record = DB::table('workspace_files')->first();
        $this->assertSame('QUARANTINED', $record->status);
        $this->assertStringStartsWith('quarantine/', $record->storage_path);
        Storage::disk('private')->assertExists($record->storage_path);

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson('/api/v1/workspace/files/'.$record->id)->assertNotFound();
    }

    public function test_upload_fails_closed_when_scanner_is_unavailable(): void
    {
        Storage::fake('private');
        [$token, $workspace] = $this->createWorkspace('scanner-down@example.com');
        $this->mock(\App\Services\FileSafetyScanner::class, function ($mock): void {
            $mock->shouldReceive('scan')->once()->andThrow(new RuntimeException('scanner unavailable'));
        });

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson('/api/v1/workspace/files', [
                'file' => UploadedFile::fake()->create('invoice.pdf', 10, 'application/pdf'),
            ])->assertStatus(503)->assertJsonPath('error.code', 'FILE_SCAN_UNAVAILABLE');

        $this->assertDatabaseCount('workspace_files', 0);
        $this->assertSame([], Storage::disk('private')->allFiles());
    }

    public function test_file_deletion_is_delayed_and_retention_command_purges_object(): void
    {
        Storage::fake('private');
        [$token, $workspace] = $this->createWorkspace('delete-file@example.com');
        $upload = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson('/api/v1/workspace/files', [
                'file' => UploadedFile::fake()->create('to-delete.pdf', 10, 'application/pdf'),
            ])->assertCreated();
        $fileId = $upload->json('data.id');
        $path = DB::table('workspace_files')->where('id', $fileId)->value('storage_path');

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->deleteJson('/api/v1/workspace/files/'.$fileId)
            ->assertStatus(202)->assertJsonPath('data.status', 'DELETION_PENDING');
        Storage::disk('private')->assertExists($path);
        $this->assertSame('DELETION_PENDING', DB::table('workspace_files')->where('id', $fileId)->value('status'));

        DB::table('workspace_files')->where('id', $fileId)->update(['deleted_at' => now()->subDays(31)]);
        $this->artisan('profitlens:files-purge')->assertExitCode(0);
        Storage::disk('private')->assertMissing($path);
        $this->assertSame('PURGED', DB::table('workspace_files')->where('id', $fileId)->value('status'));
    }


    public function test_retention_purge_does_not_mark_file_purged_when_storage_delete_fails(): void
    {
        Storage::fake('private');
        [$token, $workspace] = $this->createWorkspace('purge-failure@example.com');
        $upload = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson('/api/v1/workspace/files', [
                'file' => UploadedFile::fake()->create('purge-failure.pdf', 10, 'application/pdf'),
            ])->assertCreated();
        $fileId = $upload->json('data.id');
        $path = DB::table('workspace_files')->where('id', $fileId)->value('storage_path');

        DB::table('workspace_files')->where('id', $fileId)->update([
            'status' => 'DELETION_PENDING',
            'deleted_at' => now()->subDays(31),
        ]);

        $disk = \Mockery::mock(\Illuminate\Contracts\Filesystem\Filesystem::class);
        $disk->shouldReceive('delete')->once()->with($path)->andReturn(false);
        Storage::shouldReceive('disk')->with('private')->andReturn($disk);

        $this->artisan('profitlens:files-purge')->assertExitCode(1);
        $this->assertSame('DELETION_PENDING', DB::table('workspace_files')->where('id', $fileId)->value('status'));
    }

    public function test_branch_scope_is_deny_by_default_and_requires_an_explicit_assignment(): void
    {
        [$token, $workspace] = $this->createWorkspace('branch-scope@example.com');
        $userId = DB::table('auth_sessions')->where('token_hash', hash('sha256', $token))->value('user_id');
        DB::table('workspace_memberships')->where('workspace_id', $workspace)
            ->where('user_id', $userId)->update(['role_key' => 'MANAGER']);
        $businessId = (string) Str::uuid();
        $branchId = (string) Str::uuid();
        DB::table('businesses')->insert([
            'id' => $businessId, 'workspace_id' => $workspace, 'business_code' => 'BRANCH-1',
            'legal_name' => 'Branch Scope Store', 'timezone_name' => 'Asia/Kolkata',
            'status' => 'ACTIVE', 'created_at' => now(),
        ]);
        DB::table('branches')->insert([
            'id' => $branchId, 'workspace_id' => $workspace, 'business_id' => $businessId,
            'branch_code' => 'B1', 'name' => 'Main Branch', 'status' => 'ACTIVE', 'created_at' => now(),
        ]);
        DB::table('workspace_business_access')->insert([
            'workspace_id' => $workspace, 'user_id' => $userId, 'business_id' => $businessId, 'created_at' => now(),
        ]);

        $scope = app(\App\Services\WorkspaceBusinessAccess::class);
        \Illuminate\Support\Facades\Route::middleware([
            \App\Http\Middleware\AuthenticateApiToken::class,
            \App\Http\Middleware\ResolveWorkspace::class,
            'business.branch.scope',
        ])->get('/api/v1/workspace/businesses/{businessId}/branches/{branchId}/scope-probe', static fn () => response()->json(['allowed' => true]));

        $branchUrl = '/api/v1/workspace/businesses/'.$businessId.'/branches/'.$branchId.'/scope-probe';
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)->getJson($branchUrl)->assertNotFound();
        $this->assertFalse($scope->allowsBranch($workspace, $userId, 'MANAGER', $businessId, $branchId));

        DB::table('workspace_branch_access')->insert([
            'workspace_id' => $workspace, 'user_id' => $userId, 'business_id' => $businessId,
            'branch_id' => $branchId, 'created_at' => now(),
        ]);
        $this->assertTrue($scope->allowsBranch($workspace, $userId, 'MANAGER', $businessId, $branchId));
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)->getJson($branchUrl)->assertOk()->assertJsonPath('allowed', true);
        $this->assertFalse($scope->allowsBranch($workspace, $userId, 'MANAGER', $businessId, (string) Str::uuid()));
    }


    public function test_s3_storage_guard_requires_customer_managed_kms_key(): void
    {
        config([
            'filesystems.disks.s3.region' => 'ap-south-1',
            'filesystems.disks.s3.bucket' => 'profitlens-test',
            'filesystems.disks.s3.options.ServerSideEncryption' => 'aws:kms',
            'filesystems.disks.s3.options.SSEKMSKeyId' => null,
        ]);

        $this->expectException(\RuntimeException::class);
        app(\App\Services\FileStorageGuard::class)->assertReady('s3');
    }


    public function test_owner_can_grant_and_revoke_business_and_branch_allow_lists(): void
    {
        [$ownerToken, $workspace] = $this->createWorkspace('scope-owner@example.com');
        $memberEmail = 'scope-manager@example.com';
        $this->postJson('/api/v1/auth/register', [
            'email' => $memberEmail, 'display_name' => 'Scoped Manager',
            'password' => 'a-very-long-secret-password',
        ])->assertCreated();
        $memberToken = $this->postJson('/api/v1/auth/login', [
            'email' => $memberEmail, 'password' => 'a-very-long-secret-password',
        ])->assertOk()->json('data.token');
        $memberId = DB::table('auth_sessions')->where('token_hash', hash('sha256', $memberToken))->value('user_id');
        DB::table('workspace_memberships')->insert([
            'id' => (string) Str::uuid(), 'workspace_id' => $workspace, 'user_id' => $memberId,
            'role_key' => 'MANAGER', 'status' => 'ACTIVE', 'created_at' => now(),
        ]);

        $businessId = (string) Str::uuid();
        $branchId = (string) Str::uuid();
        DB::table('businesses')->insert([
            'id' => $businessId, 'workspace_id' => $workspace, 'business_code' => 'GRANT-1',
            'legal_name' => 'Grant Store', 'timezone_name' => 'Asia/Kolkata',
            'status' => 'ACTIVE', 'created_at' => now(),
        ]);
        DB::table('branches')->insert([
            'id' => $branchId, 'workspace_id' => $workspace, 'business_id' => $businessId,
            'branch_code' => 'G1', 'name' => 'Grant Branch', 'status' => 'ACTIVE', 'created_at' => now(),
        ]);

        $this->withToken($ownerToken)->withHeader('X-Workspace-ID', $workspace)
            ->postJson('/api/v1/workspace/members/'.$memberId.'/branch-access', [
                'business_id' => $businessId, 'branch_id' => $branchId,
            ])->assertCreated();

        $this->withToken($memberToken)->withHeader('X-Workspace-ID', $workspace)
            ->getJson('/api/v1/workspace/businesses')->assertOk()->assertJsonCount(1, 'data');

        $scope = app(\App\Services\WorkspaceBusinessAccess::class);
        $this->assertTrue($scope->allowsBranch($workspace, $memberId, 'MANAGER', $businessId, $branchId));

        $this->withToken($ownerToken)->withHeader('X-Workspace-ID', $workspace)
            ->deleteJson('/api/v1/workspace/members/'.$memberId.'/branch-access', [
                'business_id' => $businessId, 'branch_id' => $branchId,
            ])->assertNoContent();
        $this->assertFalse($scope->allowsBranch($workspace, $memberId, 'MANAGER', $businessId, $branchId));

        $this->withToken($ownerToken)->withHeader('X-Workspace-ID', $workspace)
            ->deleteJson('/api/v1/workspace/members/'.$memberId.'/business-access', [
                'business_id' => $businessId,
            ])->assertNoContent();
        $this->withToken($memberToken)->withHeader('X-Workspace-ID', $workspace)
            ->getJson('/api/v1/workspace/businesses')->assertOk()->assertJsonCount(0, 'data');

        $this->withToken($memberToken)->withHeader('X-Workspace-ID', $workspace)
            ->postJson('/api/v1/workspace/members/'.$memberId.'/business-access', [
                'business_id' => $businessId,
            ])->assertForbidden();
    }


    public function test_s3_private_disk_adapter_can_be_selected_when_kms_configuration_is_present(): void
    {
        Storage::fake('s3');
        config([
            'filesystems.private_disk' => 's3',
            'filesystems.disks.s3.region' => 'ap-south-1',
            'filesystems.disks.s3.bucket' => 'profitlens-test',
            'filesystems.disks.s3.options.ServerSideEncryption' => 'aws:kms',
            'filesystems.disks.s3.options.SSEKMSKeyId' => 'arn:aws:kms:ap-south-1:123456789012:key/test',
        ]);
        [$token, $workspace] = $this->createWorkspace('s3-disk@example.com');

        $upload = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson('/api/v1/workspace/files', [
                'file' => UploadedFile::fake()->create('s3-private.pdf', 10, 'application/pdf'),
            ])->assertCreated();

        $fileId = $upload->json('data.id');
        $record = DB::table('workspace_files')->where('id', $fileId)->first();
        $this->assertSame('s3', $record->storage_disk);
        Storage::disk('s3')->assertExists($record->storage_path);

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->get('/api/v1/workspace/files/'.$fileId)->assertOk();
    }


    public function test_file_storage_guard_rejects_unapproved_disk_names(): void
    {
        $this->expectException(\RuntimeException::class);
        app(\App\Services\FileStorageGuard::class)->assertReady('public');
    }

    public function test_cross_workspace_member_cannot_delete_another_tenants_file(): void
    {
        Storage::fake('private');
        [$ownerToken, $ownerWorkspace] = $this->createWorkspace('file-delete-owner@example.com');
        [$otherToken, $otherWorkspace] = $this->createWorkspace('file-delete-other@example.com');

        $upload = $this->withToken($ownerToken)->withHeader('X-Workspace-ID', $ownerWorkspace)
            ->postJson('/api/v1/workspace/files', [
                'file' => UploadedFile::fake()->create('tenant-private.pdf', 10, 'application/pdf'),
            ])->assertCreated();

        $fileId = $upload->json('data.id');
        $before = DB::table('workspace_files')->where('id', $fileId)->first();

        $this->withToken($otherToken)->withHeader('X-Workspace-ID', $otherWorkspace)
            ->deleteJson('/api/v1/workspace/files/'.$fileId)
            ->assertNotFound();

        $after = DB::table('workspace_files')->where('id', $fileId)->first();
        $this->assertSame($before->workspace_id, $after->workspace_id);
        $this->assertSame('AVAILABLE', $after->status);
        $this->assertNull($after->deleted_at);
        Storage::disk('private')->assertExists($before->storage_path);
    }

    public function test_inline_document_preview_is_limited_to_safe_mime_types_and_tenant_scoped(): void
    {
        Storage::fake('private');
        [$token, $workspace] = $this->createWorkspace('file-preview-owner@example.com');
        [$otherToken, $otherWorkspace] = $this->createWorkspace('file-preview-other@example.com');
        $fileId = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson('/api/v1/workspace/files', [
                'file' => UploadedFile::fake()->createWithContent('invoice.pdf', '%PDF-1.4 preview'),
            ])->assertCreated()->json('data.id');

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->get('/api/v1/workspace/files/'.$fileId.'/preview')
            ->assertOk()->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->withToken($otherToken)->withHeader('X-Workspace-ID', $otherWorkspace)
            ->getJson('/api/v1/workspace/files/'.$fileId.'/preview')->assertNotFound();

        $csvId = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson('/api/v1/workspace/files', [
                'file' => UploadedFile::fake()->createWithContent('rows.csv', "name,qty\nA,1\n"),
            ])->assertCreated()->json('data.id');
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson('/api/v1/workspace/files/'.$csvId.'/preview')->assertStatus(415);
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
