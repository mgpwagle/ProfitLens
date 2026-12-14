<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ExpenseLeakDetectorTest extends TestCase
{
    use RefreshDatabase;

    public function test_feature_is_independently_entitled_and_lists_manual_expenses(): void
    {
        [$token, $workspace, $business, $user] = $this->ownerAndBusiness('f7-independent@example.com');
        $base = "/api/v1/workspace/businesses/{$business}";
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson($base.'/expense-leak-dashboard')->assertForbidden()->assertJsonPath('error.code', 'FEATURE_LOCKED');

        $this->enableF7($workspace);
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson($base.'/expenses', $this->expensePayload())->assertCreated()
            ->assertJsonPath('data.category', 'UTILITIES');
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson($base.'/expenses')->assertOk()
            ->assertJsonPath('data.count', 1)->assertJsonPath('data.total', '750.00');
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson($base.'/expense-leak-dashboard')->assertOk()
            ->assertJsonPath('data.summary.expense_count', 1);
    }

    public function test_csv_import_is_standalone_and_invalid_batch_is_atomic(): void
    {
        [$token, $workspace, $business] = $this->ownerAndBusiness('f7-csv@example.com');
        $this->enableF7($workspace);
        $url = "/api/v1/workspace/businesses/{$business}/expenses/import";
        $csv = "vendor_name,category,expense_date,amount,currency,reference\nCity Power,UTILITIES,".now()->subDays(2)->toDateString().",750.00,INR,E-1\nMetro Water,UTILITIES,".now()->subDay()->toDateString().",250.00,INR,E-2\n";
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->post($url, ['file' => UploadedFile::fake()->createWithContent('expenses.csv', $csv)])
            ->assertCreated()->assertJsonPath('data.imported_count', 2);
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson("/api/v1/workspace/businesses/{$business}/expenses")
            ->assertOk()->assertJsonPath('data.count', 2)->assertJsonPath('data.total', '1000.00');

        $invalid = "vendor_name,category,expense_date,amount,currency\nCity Power,NOT_A_CATEGORY,".now()->toDateString().",750.00,INR\n";
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->post($url, ['file' => UploadedFile::fake()->createWithContent('invalid.csv', $invalid)])
            ->assertUnprocessable();
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson("/api/v1/workspace/businesses/{$business}/expenses")
            ->assertOk()->assertJsonPath('data.count', 2);
    }

    public function test_draft_posting_and_reversal_lifecycle_preserves_source_amount(): void
    {
        [$token, $workspace, $business] = $this->ownerAndBusiness('f7-lifecycle@example.com');
        $this->enableF7($workspace);
        $base = "/api/v1/workspace/businesses/{$business}/expenses";
        $draft = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson($base, $this->expensePayload(['status' => 'DRAFT']))
            ->assertCreated()->assertJsonPath('data.status', 'DRAFT')->json('data.id');
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson("/api/v1/workspace/businesses/{$business}/expense-leak-dashboard")
            ->assertOk()->assertJsonPath('data.summary.expense_count', 0);
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson($base."/{$draft}/post")->assertOk()->assertJsonPath('data.status', 'POSTED');
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson($base."/{$draft}/reverse", ['reason' => 'Entered against the wrong account'])
            ->assertOk()->assertJsonPath('data.status', 'REVERSED');
        $reversed = DB::table('f7_expenses')->where('id', $draft)->first();
        $this->assertSame('750.00', number_format((float) $reversed->amount, 2, '.', ''));
        $this->assertSame('Entered against the wrong account', $reversed->reversal_reason);
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson("/api/v1/workspace/businesses/{$business}/expenses")
            ->assertOk()->assertJsonPath('data.count', 0);
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson($base."/{$draft}/reverse", ['reason' => 'Repeated request'])
            ->assertOk()->assertJsonPath('data.status', 'REVERSED');
    }

    public function test_duplicate_candidate_can_be_acknowledged_and_expense_corrected(): void
    {
        [$token, $workspace, $business] = $this->ownerAndBusiness('f7-duplicate@example.com');
        $this->enableF7($workspace);
        $base = "/api/v1/workspace/businesses/{$business}";
        $this->createExpense($workspace, $business, $this->ownerId($workspace), ['expense_date' => now()->subDays(2)->toDateString()]);
        $this->createExpense($workspace, $business, $this->ownerId($workspace), ['expense_date' => now()->subDay()->toDateString()]);
        $dashboard = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson($base.'/expense-leak-dashboard')->assertOk();
        $alert = collect($dashboard->json('data.alerts'))->firstWhere('type', 'DUPLICATE_CANDIDATE');
        $this->assertNotNull($alert);
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson($base.'/expense-alerts/'.$alert['id'].'/actions', [
                'action' => 'ACKNOWLEDGED', 'owner_note' => 'Checked original receipts',
            ])->assertOk()->assertJsonPath('data.workflow_status', 'ACKNOWLEDGED');
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson($base.'/expense-alerts/'.$alert['id'].'/actions', ['action' => 'DISMISSED', 'owner_note' => 'Verified this is a separate utility bill'])
            ->assertOk()->assertJsonPath('data.workflow_status', 'DISMISSED');
        $expenseId = (string) DB::table('f7_expenses')->where('workspace_id', $workspace)->value('id');
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->putJson($base.'/expenses/'.$expenseId, ['category' => 'OFFICE_ADMINISTRATION', 'amount' => '9999.00'])
            ->assertOk()->assertJsonPath('data.category', 'OFFICE_ADMINISTRATION')
            ->assertJsonPath('data.amount', '750.00');
    }

    public function test_dismissal_requires_an_owner_reason(): void
    {
        [$token, $workspace, $business, $user] = $this->ownerAndBusiness('f7-dismiss-reason@example.com');
        $this->enableF7($workspace);
        $this->createExpense($workspace, $business, $user, ['expense_date' => now()->subDays(2)->toDateString()]);
        $this->createExpense($workspace, $business, $user, ['expense_date' => now()->subDay()->toDateString()]);
        $dashboard = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson("/api/v1/workspace/businesses/{$business}/expense-leak-dashboard")->assertOk();
        $alert = collect($dashboard->json('data.alerts'))->firstWhere('type', 'DUPLICATE_CANDIDATE');
        $this->assertNotNull($alert);
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$business}/expense-alerts/{$alert['id']}/actions", ['action' => 'DISMISSED'])
            ->assertUnprocessable();
    }

    public function test_duplicate_reference_from_a_different_vendor_is_not_a_false_positive(): void
    {
        [$token, $workspace, $business, $user] = $this->ownerAndBusiness('f7-duplicate-vendor@example.com');
        $this->enableF7($workspace);
        $this->createExpense($workspace, $business, $user, [
            'vendor_name' => 'City Power', 'reference' => 'INV-100', 'amount' => '750.00',
            'expense_date' => now()->subDays(2)->toDateString(),
        ]);
        $this->createExpense($workspace, $business, $user, [
            'vendor_name' => 'Metro Water', 'reference' => 'INV-100', 'amount' => '750.00',
            'expense_date' => now()->subDay()->toDateString(),
        ]);

        $response = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson("/api/v1/workspace/businesses/{$business}/expense-leak-dashboard")->assertOk();

        $this->assertEmpty(collect($response->json('data.alerts'))
            ->where('type', 'DUPLICATE_CANDIDATE')->all());
    }

    public function test_mixed_currency_totals_are_never_added_together(): void
    {
        [$token, $workspace, $business, $user] = $this->ownerAndBusiness('f7-currency@example.com');
        $this->enableF7($workspace);
        $this->createExpense($workspace, $business, $user, ['currency' => 'INR', 'amount' => '750.00']);
        $this->createExpense($workspace, $business, $user, ['currency' => 'USD', 'amount' => '750.00', 'reference' => 'USD-1']);

        $base = "/api/v1/workspace/businesses/{$business}";
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson($base.'/expenses')->assertOk()
            ->assertJsonPath('data.total', null)
            ->assertJsonPath('data.totals_by_currency.INR', '750.00')
            ->assertJsonPath('data.totals_by_currency.USD', '750.00');
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson($base.'/expense-leak-dashboard')->assertOk()
            ->assertJsonPath('data.summary.expense_total', null)
            ->assertJsonPath('data.summary.currency', null);
    }

    public function test_spend_spike_requires_sufficient_same_currency_history(): void
    {
        [$token, $workspace, $business, $user] = $this->ownerAndBusiness('f7-spike@example.com');
        $this->enableF7($workspace);
        for ($i = 1; $i <= 3; $i++) {
            $this->createExpense($workspace, $business, $user, [
                'expense_date' => now()->subDays(35 + $i)->toDateString(), 'amount' => '200.00',
            ]);
            $this->createExpense($workspace, $business, $user, [
                'expense_date' => now()->subDays(1 + $i)->toDateString(), 'amount' => '500.00',
            ]);
        }
        $response = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson("/api/v1/workspace/businesses/{$business}/expense-leak-dashboard")->assertOk();
        $this->assertNotEmpty(collect($response->json('data.alerts'))->where('type', 'SPEND_SPIKE')->all());
    }

    public function test_recurring_change_is_detected_from_four_comparable_charges(): void
    {
        [$token, $workspace, $business, $user] = $this->ownerAndBusiness('f7-recurring@example.com');
        $this->enableF7($workspace);
        foreach ([28 => '100.00', 21 => '100.00', 14 => '100.00', 7 => '250.00'] as $days => $amount) {
            $this->createExpense($workspace, $business, $user, ['expense_date' => now()->subDays($days)->toDateString(), 'amount' => $amount]);
        }
        $response = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson("/api/v1/workspace/businesses/{$business}/expense-leak-dashboard")->assertOk();
        $this->assertNotEmpty(collect($response->json('data.alerts'))->where('type', 'RECURRING_CHANGE')->all());
    }

    public function test_monthly_recurring_change_uses_longer_history_window(): void
    {
        [$token, $workspace, $business, $user] = $this->ownerAndBusiness('f7-monthly@example.com');
        $this->enableF7($workspace);
        foreach ([95 => '100.00', 65 => '100.00', 35 => '100.00', 5 => '250.00'] as $days => $amount) {
            $this->createExpense($workspace, $business, $user, [
                'expense_date' => now()->subDays($days)->toDateString(), 'amount' => $amount,
            ]);
        }
        $response = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson("/api/v1/workspace/businesses/{$business}/expense-leak-dashboard")->assertOk();
        $this->assertNotEmpty(collect($response->json('data.alerts'))->where('type', 'RECURRING_CHANGE')->all());
    }

    public function test_irregular_expense_dates_do_not_form_a_recurring_series(): void
    {
        [$token, $workspace, $business, $user] = $this->ownerAndBusiness('f7-irregular@example.com');
        $this->enableF7($workspace);
        foreach ([50, 43, 22, 7] as $days) {
            $this->createExpense($workspace, $business, $user, [
                'expense_date' => now()->subDays($days)->toDateString(), 'amount' => $days === 7 ? '250.00' : '100.00',
            ]);
        }
        $response = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson("/api/v1/workspace/businesses/{$business}/expense-leak-dashboard")->assertOk();
        $this->assertEmpty(collect($response->json('data.alerts'))->where('type', 'RECURRING_CHANGE')->all());
    }

    public function test_business_scope_isolation_and_dismiss_action_validation(): void
    {
        [$token, $workspace, $business, $user] = $this->ownerAndBusiness('f7-scope@example.com');
        $this->enableF7($workspace);
        $otherBusiness = (string) Str::uuid();
        DB::table('businesses')->insert([
            'id' => $otherBusiness, 'workspace_id' => $workspace, 'business_code' => 'OTHER',
            'legal_name' => 'Other Business', 'timezone_name' => 'Asia/Kolkata',
            'status' => 'ACTIVE', 'created_at' => now(),
        ]);
        $this->createExpense($workspace, $business, $user);
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson("/api/v1/workspace/businesses/{$otherBusiness}/expenses")
            ->assertOk()->assertJsonPath('data.count', 0);
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$business}/expense-alerts/not-a-real-alert/actions", ['action' => 'DISMISSED'])
            ->assertNotFound();
    }


    public function test_comparable_annual_seasonality_suppresses_a_false_spend_spike(): void
    {
        [$token, $workspace, $business, $user] = $this->ownerAndBusiness('f7-seasonality@example.com');
        $this->enableF7($workspace);
        for ($i = 1; $i <= 3; $i++) {
            $this->createExpense($workspace, $business, $user, [
                'expense_date' => now()->subDays(35 + $i)->toDateString(), 'amount' => '200.00',
            ]);
            $this->createExpense($workspace, $business, $user, [
                'expense_date' => now()->subDays(1 + $i)->toDateString(), 'amount' => '500.00',
            ]);
            $this->createExpense($workspace, $business, $user, [
                'expense_date' => now()->subDays(366 + $i)->toDateString(), 'amount' => '500.00',
            ]);
        }
        $response = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson("/api/v1/workspace/businesses/{$business}/expense-leak-dashboard")->assertOk();
        $this->assertEmpty(collect($response->json('data.alerts'))->where('type', 'SPEND_SPIKE')->all());
    }

    public function test_expenses_cannot_be_read_across_workspace_tenants(): void
    {
        [$token, $workspace, $business, $user] = $this->ownerAndBusiness('f7-cross-tenant@example.com');
        $this->enableF7($workspace);
        $other = $this->withToken($token)->postJson('/api/v1/workspaces', [
            'name' => 'Separate Tenant', 'base_currency' => 'INR',
        ])->assertCreated()->json('data.workspace_id');
        $this->enableF7($other);
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$business}/expenses", $this->expensePayload())->assertCreated();
        $this->withToken($token)->withHeader('X-Workspace-ID', $other)
            ->getJson("/api/v1/workspace/businesses/{$business}/expenses")->assertNotFound();
    }

    private function expensePayload(array $overrides = []): array
    {
        return array_merge([
            'vendor_name' => 'City Power', 'category' => 'UTILITIES',
            'description' => 'Monthly electricity', 'expense_date' => now()->subDays(5)->toDateString(),
            'amount' => '750.00', 'currency' => 'INR', 'reference' => 'ELEC-001',
        ], $overrides);
    }

    private function createExpense(string $workspace, string $business, string $user, array $overrides = []): string
    {
        $id = (string) Str::uuid();
        $payload = $this->expensePayload($overrides);
        DB::table('f7_expenses')->insert([
            'id' => $id, 'workspace_id' => $workspace, 'business_id' => $business,
            'vendor_name' => $payload['vendor_name'], 'vendor_normalized' => mb_strtolower($payload['vendor_name']),
            'category' => $payload['category'], 'description' => $payload['description'],
            'expense_date' => $payload['expense_date'], 'amount' => $payload['amount'],
            'currency' => $payload['currency'], 'reference' => $payload['reference'],
            'status' => 'POSTED', 'source_type' => 'MANUAL', 'created_by_user_id' => $user,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        return $id;
    }

    private function enableF7(string $workspace): void
    {
        DB::table('workspace_feature_entitlements')->insert([
            'id' => (string) Str::uuid(), 'workspace_id' => $workspace,
            'feature_key' => 'expense_leak_detector', 'enabled' => true,
            'valid_from' => null, 'valid_until' => null, 'source' => 'TEST',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function ownerId(string $workspace): string
    {
        return (string) DB::table('workspace_memberships')->where('workspace_id', $workspace)->value('user_id');
    }

    private function ownerAndBusiness(string $email): array
    {
        $user = $this->postJson('/api/v1/auth/register', [
            'email' => $email, 'display_name' => 'F7 Owner', 'password' => 'a-very-long-secret-password',
        ])->assertCreated()->json('data.user.id');
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => $email, 'password' => 'a-very-long-secret-password',
        ])->assertOk()->json('data.token');
        $workspace = $this->withToken($token)->postJson('/api/v1/workspaces', [
            'name' => 'F7 Workspace', 'base_currency' => 'INR',
        ])->assertCreated()->json('data.workspace_id');
        $business = (string) Str::uuid();
        DB::table('businesses')->insert([
            'id' => $business, 'workspace_id' => $workspace, 'business_code' => 'MAIN',
            'legal_name' => 'F7 Business', 'timezone_name' => 'Asia/Kolkata',
            'status' => 'ACTIVE', 'created_at' => now(),
        ]);
        return [$token, $workspace, $business, (string) $user];
    }
}
