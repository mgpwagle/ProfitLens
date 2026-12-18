<?php

namespace App\Repositories;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

final class F10DecisionAssistantRepository
{
    public function activeBusiness(string $workspaceId,string $businessId): bool
    {
        return DB::table('businesses')->where('workspace_id',$workspaceId)->where('id',$businessId)->where('status','ACTIVE')->exists();
    }
    public function tableExists(string $table): bool
    {
        if (! in_array($table, ['sales_fulfilments', 'f7_expenses', 'f8_complaint_cases'], true)) {
            return false;
        }

        return Schema::hasTable($table);
    }
    public function sourceCount(string $table,string $workspaceId,string $businessId,string $dateColumn,string $from,string $to,?string $statusColumn,?string $statusValue): int
    {
        $supportedSources = [
            'sales_fulfilments' => ['fulfilled_date', 'status'],
            'f7_expenses' => ['expense_date', 'status'],
            'f8_complaint_cases' => ['occurred_at', null],
        ];
        if (! isset($supportedSources[$table])
            || $supportedSources[$table][0] !== $dateColumn
            || $supportedSources[$table][1] !== $statusColumn
        ) {
            return 0;
        }

        if (! Schema::hasTable($table)) {
            return 0;
        }

        $query=DB::table($table)->where('workspace_id',$workspaceId)->where('business_id',$businessId)
            ->whereDate($dateColumn,'>=',$from)->whereDate($dateColumn,'<=',$to);
        if($statusColumn!==null)$query->where($statusColumn,$statusValue);
        return $query->count();
    }
    public function reserveQuota(string $workspaceId,string $businessId,string $userId): array
    {
        return DB::transaction(function()use($workspaceId,$businessId,$userId):array{
            $entitlement=DB::table('workspace_feature_entitlements')->where('workspace_id',$workspaceId)
                ->where('feature_key','ai_business_decision_assistant')->where('enabled',true)
                ->where(fn($q)=>$q->whereNull('valid_from')->orWhere('valid_from','<=',now()))
                ->where(fn($q)=>$q->whereNull('valid_until')->orWhere('valid_until','>',now()))
                ->lockForUpdate()->first();
            if (! $entitlement) {
                return ['allowed' => false, 'http_status' => 403, 'message' => 'The AI Business Decision Assistant feature is not enabled.'];
            }

            $tier = strtoupper((string) ($entitlement->plan_tier ?? ''));
            if (! in_array($tier, ['GROWTH', 'PRO'], true)) {
                return ['allowed' => false, 'http_status' => 403, 'message' => 'An active Growth or Pro F10 plan assignment is required.'];
            }

            if ($entitlement->monthly_quota === null || (int) $entitlement->monthly_quota <= 0) {
                return ['allowed' => false, 'http_status' => 403, 'message' => 'The Growth/Pro monthly F10 quota has not been configured for this workspace.'];
            }

            $quota = (int) $entitlement->monthly_quota;
            $used=(int)DB::table('f10_usage_events')->where('workspace_id',$workspaceId)
                ->where('feature_key','ai_business_decision_assistant')->where('created_at','>=',now()->startOfMonth())->sum('units');
            if ($used >= $quota) {
                return ['allowed' => false, 'http_status' => 429, 'message' => 'The monthly F10 question quota has been reached.'];
            }
            DB::table('f10_usage_events')->insert(['id'=>(string)Str::uuid(),'workspace_id'=>$workspaceId,'business_id'=>$businessId,'user_id'=>$userId,'feature_key'=>'ai_business_decision_assistant','event_type'=>'QUESTION','units'=>1,'created_at'=>now()]);
            return ['allowed' => true, 'tier' => $tier, 'quota' => $quota, 'used' => $used + 1];
        });
    }
    public function conversation(string $workspaceId,string $businessId,string $id): ?object
    {
        return DB::table('f10_conversations')->where('workspace_id',$workspaceId)->where('business_id',$businessId)->where('id',$id)->first();
    }
    public function createConversation(string $workspaceId,string $businessId,string $userId,string $id,string $question): void
    {
        DB::table('f10_conversations')->insert(['id'=>$id,'workspace_id'=>$workspaceId,'business_id'=>$businessId,'user_id'=>$userId,'title'=>mb_substr($question,0,150),'status'=>'OPEN','created_at'=>now(),'updated_at'=>now()]);
    }
    public function persistAnswer(string $workspaceId,string $businessId,string $userId,string $conversationId,string $question,array $answer,string $userMessageId,string $assistantMessageId): void
    {
        DB::transaction(function()use($workspaceId,$businessId,$userId,$conversationId,$question,$answer,$userMessageId,$assistantMessageId):void{
            DB::table('f10_messages')->insert(['id'=>$userMessageId,'workspace_id'=>$workspaceId,'business_id'=>$businessId,'conversation_id'=>$conversationId,'user_id'=>$userId,'role'=>'USER','content'=>$question,'created_at'=>now()]);
            DB::table('f10_messages')->insert(['id'=>$assistantMessageId,'workspace_id'=>$workspaceId,'business_id'=>$businessId,'conversation_id'=>$conversationId,'user_id'=>null,'role'=>'ASSISTANT','content'=>$answer['answer'],'answer_status'=>$answer['status'],'confidence'=>$answer['confidence'],'answer_payload'=>json_encode($answer),'created_at'=>now()]);
            foreach(($answer['suggested_actions']??[]) as $suggestion) DB::table('f10_action_proposals')->insert(['id'=>(string)Str::uuid(),'workspace_id'=>$workspaceId,'business_id'=>$businessId,'conversation_id'=>$conversationId,'message_id'=>$assistantMessageId,'user_id'=>$userId,'action_key'=>$suggestion['action_key'],'description'=>$suggestion['description'],'status'=>'PENDING','created_at'=>now()]);
            DB::table('f10_conversations')->where('workspace_id',$workspaceId)->where('business_id',$businessId)->where('id',$conversationId)->update(['updated_at'=>now()]);
        });
    }
    public function proposalsForMessage(string $workspaceId,string $businessId,string $conversationId,string $messageId): Collection
    {
        return DB::table('f10_action_proposals')->where('workspace_id',$workspaceId)->where('business_id',$businessId)->where('conversation_id',$conversationId)->where('message_id',$messageId)->get();
    }
    public function expenseSummary(string $workspaceId,string $businessId,string $from,string $to): Collection
    {
        return DB::table('f7_expenses')->where('workspace_id',$workspaceId)->where('business_id',$businessId)->where('status','POSTED')->whereBetween('expense_date',[$from,$to])->selectRaw('currency, COUNT(*) as record_count, SUM(amount) as total_amount')->groupBy('currency')->get();
    }
    public function complaintSummary(string $workspaceId,string $businessId,string $from,string $to): Collection
    {
        return DB::table('f8_complaint_cases')->where('workspace_id',$workspaceId)->where('business_id',$businessId)->whereDate('occurred_at','>=',$from)->whereDate('occurred_at','<=',$to)->selectRaw('status, COUNT(*) as record_count')->groupBy('status')->get();
    }
    public function history(string $workspaceId,string $businessId): Collection
    {
        return DB::table('f10_conversations')->where('workspace_id',$workspaceId)->where('business_id',$businessId)->orderByDesc('updated_at')->limit(50)->get();
    }
    public function messages(string $workspaceId,string $businessId,string $conversationId): Collection
    {
        return DB::table('f10_messages')->where('workspace_id',$workspaceId)->where('business_id',$businessId)->where('conversation_id',$conversationId)->orderBy('created_at')->orderByRaw("CASE WHEN role = 'USER' THEN 0 ELSE 1 END")->orderBy('id')->get();
    }
    public function assistantMessage(string $workspaceId,string $businessId,string $messageId): ?object
    {
        return DB::table('f10_messages')->where('workspace_id',$workspaceId)->where('business_id',$businessId)->where('id',$messageId)->where('role','ASSISTANT')->first();
    }
    public function saveFeedback(string $workspaceId,string $businessId,string $messageId,string $userId,array $data): void
    {
        DB::table('f10_feedback')->updateOrInsert(['workspace_id'=>$workspaceId,'business_id'=>$businessId,'message_id'=>$messageId,'user_id'=>$userId],['id'=>(string)Str::uuid(),'rating'=>$data['rating'],'reason_code'=>$data['reason_code']??null,'comment'=>$data['comment']??null,'created_at'=>now()]);
    }
    public function proposal(string $workspaceId,string $businessId,string $proposalId): ?object
    {
        return DB::table('f10_action_proposals')->where('workspace_id',$workspaceId)->where('business_id',$businessId)->where('id',$proposalId)->first();
    }
    public function decideProposal(string $workspaceId,string $businessId,string $proposalId,array $data): int
    {
        return DB::table('f10_action_proposals')->where('workspace_id',$workspaceId)->where('business_id',$businessId)->where('id',$proposalId)->where('status','PENDING')->update(['status'=>$data['decision'],'owner_note'=>$data['owner_note']??null,'decided_at'=>now()]);
    }
}
