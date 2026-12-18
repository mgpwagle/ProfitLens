<?php

namespace App\Http\Controllers\Api\V1;

use App\BusinessObjects\Features\F10DecisionAssistantWorkflowBusinessObject;
use App\Http\Controllers\Controller;
use App\Services\FeatureEntitlementService;
use App\Services\WorkspaceBusinessAccess;
use Illuminate\Http\Request;

use App\BusinessObjects\Features\F10DecisionAssistantBusinessObject;

class DecisionAssistantController extends Controller
{
    public function __construct(private readonly F10DecisionAssistantWorkflowBusinessObject $businessObject)
    {
    }

    public function context(Request $request, string $businessId, WorkspaceBusinessAccess $access, FeatureEntitlementService $entitlements, F10DecisionAssistantBusinessObject $bo)
    {
        return $this->businessObject->context($request, $businessId, $access, $entitlements, $bo);
    }

    public function ask(Request $request, string $businessId, WorkspaceBusinessAccess $access, FeatureEntitlementService $entitlements, F10DecisionAssistantBusinessObject $bo)
    {
        return $this->businessObject->ask($request, $businessId, $access, $entitlements, $bo);
    }

    public function history(Request $request, string $businessId, WorkspaceBusinessAccess $access, F10DecisionAssistantBusinessObject $bo)
    {
        return $this->businessObject->history($request, $businessId, $access, $bo);
    }

    public function showConversation(Request $request, string $businessId, string $conversationId, WorkspaceBusinessAccess $access, F10DecisionAssistantBusinessObject $bo)
    {
        return $this->businessObject->showConversation($request, $businessId, $conversationId, $access, $bo);
    }

    public function feedback(Request $request, string $businessId, string $messageId, WorkspaceBusinessAccess $access, F10DecisionAssistantBusinessObject $bo)
    {
        return $this->businessObject->feedback($request, $businessId, $messageId, $access, $bo);
    }

    public function decideProposal(Request $request, string $businessId, string $proposalId, WorkspaceBusinessAccess $access, F10DecisionAssistantBusinessObject $bo)
    {
        return $this->businessObject->decideProposal($request, $businessId, $proposalId, $access, $bo);
    }
}
