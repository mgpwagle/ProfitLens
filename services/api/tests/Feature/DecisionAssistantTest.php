<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class DecisionAssistantTest extends TestCase
{
    use RefreshDatabase;

    public function test_context_is_entitlement_gated_and_does_not_treat_parked_f9_as_trusted(): void
    {
        [$token, $workspace, $business] = $this->ownerAndBusiness('f10-context@example.com');
        $url = "/api/v1/workspace/businesses/{$business}/decision-assistant/context?from=2026-12-01&to=2026-12-13";

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson($url)->assertForbidden()
            ->assertJsonPath('error.code', 'FEATURE_LOCKED');

        DB::table('workspace_feature_entitlements')->insert([
            'id' => (string) Str::uuid(), 'workspace_id' => $workspace,
            'feature_key' => 'ai_business_decision_assistant', 'enabled' => true,
            'valid_from' => null, 'valid_until' => null, 'source' => 'TEST',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson($url)->assertOk()
            ->assertJsonPath('data.mode', 'DETERMINISTIC_EVIDENCE_ONLY')
            ->assertJsonPath('data.provider_generation', 'DISABLED')
            ->assertJsonPath('data.sources.3.source', 'F9')
            ->assertJsonPath('data.sources.3.status', 'UNVERIFIED')
            ->assertJsonPath('data.sources.3.evidence', [])
            ->assertJsonPath('data.recommendations', []);
    }

    public function test_context_rejects_invalid_and_overlong_periods(): void
    {
        [$token, $workspace, $business] = $this->ownerAndBusiness('f10-period@example.com');
        DB::table('workspace_feature_entitlements')->insert([
            'id' => (string) Str::uuid(), 'workspace_id' => $workspace,
            'feature_key' => 'ai_business_decision_assistant', 'enabled' => true,
            'valid_from' => null, 'valid_until' => null, 'source' => 'TEST',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson("/api/v1/workspace/businesses/{$business}/decision-assistant/context?from=2025-01-01&to=2026-12-13")
            ->assertUnprocessable();
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson("/api/v1/workspace/businesses/{$business}/decision-assistant/context?from=2026-12-13&to=2026-12-01")
            ->assertUnprocessable();
    }


    public function test_growth_tier_question_is_abstained_persisted_and_feedback_is_saved_with_monthly_quota(): void
    {
        [$token, $workspace, $business] = $this->ownerAndBusiness('f10-ask@example.com');
        DB::table('workspace_feature_entitlements')->insert([
            'id' => (string) Str::uuid(), 'workspace_id' => $workspace,
            'feature_key' => 'ai_business_decision_assistant', 'enabled' => true,
            'valid_from' => null, 'valid_until' => null, 'source' => 'TEST',
            'plan_tier' => 'GROWTH', 'monthly_quota' => 2,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $url = "/api/v1/workspace/businesses/{$business}/decision-assistant/ask";
        $response = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson($url, [
                'question' => 'What is my sales growth?',
                'from' => '2026-12-01', 'to' => '2026-12-13',
            ])->assertCreated()
            ->assertJsonPath('data.answer.status', 'ABSTAINED')
            ->assertJsonPath('data.answer.confidence', 0)
            ->assertJsonPath('data.answer.citations', [])
            ->assertJsonPath('data.usage.used', 1)
            ->assertJsonPath('data.usage.limit', 2)
            ->assertJsonPath('data.usage.tier', 'GROWTH');

        $conversationId = $response->json('data.conversation_id');
        $messageId = $response->json('data.message_id');
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson("/api/v1/workspace/businesses/{$business}/decision-assistant/conversations/{$conversationId}")
            ->assertOk()->assertJsonPath('data.messages.1.answer_status', 'ABSTAINED');

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$business}/decision-assistant/messages/{$messageId}/feedback", [
                'rating' => 'REPORT_ISSUE', 'comment' => 'Unsupported question was correctly declined.',
            ])->assertOk()->assertJsonPath('data.saved', true);

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson($url, ['question' => 'What is my profit?', 'from' => '2026-12-01', 'to' => '2026-12-13'])
            ->assertCreated()->assertJsonPath('data.usage.used', 2);

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson($url, ['question' => 'How is cash flow?', 'from' => '2026-12-01', 'to' => '2026-12-13'])
            ->assertStatus(429);
    }

    public function test_f10_requires_explicit_growth_or_pro_tier_assignment(): void
    {
        [$token, $workspace, $business] = $this->ownerAndBusiness('f10-no-tier@example.com');
        DB::table('workspace_feature_entitlements')->insert([
            'id' => (string) Str::uuid(), 'workspace_id' => $workspace,
            'feature_key' => 'ai_business_decision_assistant', 'enabled' => true,
            'valid_from' => null, 'valid_until' => null, 'source' => 'TEST',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$business}/decision-assistant/ask", [
                'question' => 'What is my sales growth?',
            ])->assertForbidden();
    }


    public function test_expense_question_returns_exact_total_source_and_owner_review_proposal(): void
    {
        [$token, $workspace, $business] = $this->ownerAndBusiness('f10-expense@example.com');
        $userId = (string) DB::table('auth_sessions')->where('token_hash', hash('sha256', $token))->value('user_id');
        foreach ([
            ['2026-12-02', '120.50'],
            ['2026-12-05', '79.50'],
        ] as [$date, $amount]) {
            DB::table('f7_expenses')->insert([
                'id' => (string) Str::uuid(), 'workspace_id' => $workspace, 'business_id' => $business,
                'vendor_name' => 'Test supplier', 'vendor_normalized' => 'test supplier',
                'category' => 'UTILITIES', 'description' => 'Test expense',
                'expense_date' => $date, 'amount' => $amount, 'currency' => 'INR',
                'status' => 'POSTED', 'source_type' => 'MANUAL', 'created_by_user_id' => $userId,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        DB::table('workspace_feature_entitlements')->insert([
            ['id' => (string) Str::uuid(), 'workspace_id' => $workspace,
             'feature_key' => 'ai_business_decision_assistant', 'enabled' => true,
             'valid_from' => null, 'valid_until' => null, 'source' => 'TEST',
             'plan_tier' => 'PRO', 'monthly_quota' => 1000, 'created_at' => now(), 'updated_at' => now()],
            ['id' => (string) Str::uuid(), 'workspace_id' => $workspace,
             'feature_key' => 'expense_leak_detector', 'enabled' => true,
             'valid_from' => null, 'valid_until' => null, 'source' => 'TEST',
             'plan_tier' => 'PRO', 'monthly_quota' => 1000,
             'created_at' => now(), 'updated_at' => now()],
        ]);

        $response = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$business}/decision-assistant/ask", [
                'question' => 'What were my total expenses?',
                'from' => '2026-12-01', 'to' => '2026-12-13',
            ])->assertCreated()
            ->assertJsonPath('data.answer.status', 'ANSWERED')
            ->assertJsonPath('data.answer.facts.0.value', '200.00')
            ->assertJsonPath('data.answer.facts.0.currency', 'INR')
            ->assertJsonPath('data.answer.citations.0.source', 'F7')
            ->assertJsonPath('data.proposals.0.status', 'PENDING');

        $proposalId = $response->json('data.proposals.0.id');
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$business}/decision-assistant/proposals/{$proposalId}/decision", [
                'decision' => 'CONFIRMED', 'owner_note' => 'Will review expense categories.',
            ])->assertOk()->assertJsonPath('data.status', 'CONFIRMED')
            ->assertJsonPath('data.executed', false);
    }


    public function test_decision_assistant_cannot_read_another_workspaces_business_or_history(): void
    {
        [$tokenA, $workspaceA, $businessA] = $this->ownerAndBusiness('f10-tenant-a@example.com');
        [$tokenB, $workspaceB, $businessB] = $this->ownerAndBusiness('f10-tenant-b@example.com');

        DB::table('workspace_feature_entitlements')->insert([
            [
                'id' => (string) Str::uuid(), 'workspace_id' => $workspaceA,
                'feature_key' => 'ai_business_decision_assistant', 'enabled' => true,
                'valid_from' => null, 'valid_until' => null, 'source' => 'TEST',
                'plan_tier' => 'GROWTH', 'monthly_quota' => 10,
                'created_at' => now(), 'updated_at' => now(),
            ],
            [
                'id' => (string) Str::uuid(), 'workspace_id' => $workspaceB,
                'feature_key' => 'ai_business_decision_assistant', 'enabled' => true,
                'valid_from' => null, 'valid_until' => null, 'source' => 'TEST',
                'plan_tier' => 'GROWTH', 'monthly_quota' => 10,
                'created_at' => now(), 'updated_at' => now(),
            ],
        ]);

        $this->withToken($tokenA)->withHeader('X-Workspace-ID', $workspaceA)
            ->getJson("/api/v1/workspace/businesses/{$businessB}/decision-assistant/context")
            ->assertNotFound();

        $this->withToken($tokenA)->withHeader('X-Workspace-ID', $workspaceA)
            ->postJson("/api/v1/workspace/businesses/{$businessB}/decision-assistant/ask", [
                'question' => 'What were my expenses?',
            ])->assertNotFound();

        $this->withToken($tokenB)->withHeader('X-Workspace-ID', $workspaceB)
            ->getJson("/api/v1/workspace/businesses/{$businessB}/decision-assistant/conversations")
            ->assertOk()->assertJsonCount(0, 'data');
    }

    /** @return array{string, string, string} */
    private function ownerAndBusiness(string $email): array
    {
        $this->postJson('/api/v1/auth/register', [
            'email' => $email, 'display_name' => 'F10 Owner',
            'password' => 'a-very-long-secret-password',
        ])->assertCreated();
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => $email, 'password' => 'a-very-long-secret-password',
        ])->assertOk()->json('data.token');
        $workspace = $this->withToken($token)->postJson('/api/v1/workspaces', [
            'name' => 'F10 Workspace', 'base_currency' => 'INR',
        ])->assertCreated()->json('data.workspace_id');
        $business = (string) Str::uuid();
        DB::table('businesses')->insert([
            'id' => $business, 'workspace_id' => $workspace, 'business_code' => 'MAIN',
            'legal_name' => 'F10 Business', 'timezone_name' => 'Asia/Kolkata',
            'status' => 'ACTIVE', 'created_at' => now(),
        ]);
        return [$token, $workspace, $business];
    }
}
