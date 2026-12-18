<?php
namespace App\Http\Controllers\Api\V1;
use App\Http\Controllers\Controller;
use App\Http\Workflows\Api\V1\F10DecisionAssistantWorkflowHandler;
use App\Services\FeatureEntitlementService;
use App\Services\WorkspaceBusinessAccess;
use App\BusinessObjects\Features\F10DecisionAssistantBusinessObject;
use Illuminate\Http\Request;
final class DecisionAssistantController extends Controller
{
 public function __construct(private readonly F10DecisionAssistantWorkflowHandler $handler) {}
 public function context(Request $r,string $businessId,WorkspaceBusinessAccess $a,FeatureEntitlementService $e,F10DecisionAssistantBusinessObject $bo){return $this->handler->context($r,$businessId,$a,$e,$bo);}
 public function ask(Request $r,string $businessId,WorkspaceBusinessAccess $a,FeatureEntitlementService $e,F10DecisionAssistantBusinessObject $bo){return $this->handler->ask($r,$businessId,$a,$e,$bo);}
 public function history(Request $r,string $businessId,WorkspaceBusinessAccess $a,F10DecisionAssistantBusinessObject $bo){return $this->handler->history($r,$businessId,$a,$bo);}
 public function showConversation(Request $r,string $businessId,string $conversationId,WorkspaceBusinessAccess $a,F10DecisionAssistantBusinessObject $bo){return $this->handler->showConversation($r,$businessId,$conversationId,$a,$bo);}
 public function feedback(Request $r,string $businessId,string $messageId,WorkspaceBusinessAccess $a,F10DecisionAssistantBusinessObject $bo){return $this->handler->feedback($r,$businessId,$messageId,$a,$bo);}
 public function decideProposal(Request $r,string $businessId,string $proposalId,WorkspaceBusinessAccess $a,F10DecisionAssistantBusinessObject $bo){return $this->handler->decideProposal($r,$businessId,$proposalId,$a,$bo);}
}
