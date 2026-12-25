<?php

namespace App\Http\Workflows\Api\V1;

use App\BusinessObjects\Features\F3CustomerRetentionBusinessObject;
use App\Services\WorkspaceBusinessAccess;
use Illuminate\Http\Request;

final class F3CustomerRetentionWorkflowHandler
{
    private function authorize(Request $request, string $businessId, WorkspaceBusinessAccess $access): string
    {
        $workspace = (string) $request->attributes->get('workspace_id');
        $membership = $request->attributes->get('workspace_membership');
        abort_unless($membership !== null && $access->allows($workspace, (string) $request->user()->id, (string) $membership->role_key, $businessId), 404);
        return $workspace;
    }

    public function dashboard(Request $request, string $businessId, WorkspaceBusinessAccess $access, F3CustomerRetentionBusinessObject $bo)
    {
        $workspace = $this->authorize($request, $businessId, $access);
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'lapsed_days' => ['nullable', 'integer', 'in:30,60,90,120'],
        ]);
        return response()->json(['data' => $bo->get(array_merge($data, ['workspace_id' => $workspace, 'business_id' => $businessId]))]);
    }

    public function customerDetail(Request $request, string $businessId, string $customerId, WorkspaceBusinessAccess $access, F3CustomerRetentionBusinessObject $bo)
    {
        $workspace = $this->authorize($request, $businessId, $access);
        $data = $request->validate(['to' => ['nullable', 'date_format:Y-m-d']]);
        return response()->json(['data' => $bo->customerDetail($workspace, $businessId, $customerId, $data['to'] ?? date('Y-m-d'))]);
    }

    public function assignCustomer(Request $request, string $businessId, string $transactionId, WorkspaceBusinessAccess $access, F3CustomerRetentionBusinessObject $bo)
    {
        $workspace = $this->authorize($request, $businessId, $access);
        $data = $request->validate(['customer_id' => ['nullable', 'uuid']]);
        $bo->assignCustomer($workspace, $businessId, $transactionId, $data['customer_id'] ?? null);
        return response()->json(['data' => ['transaction_id' => $transactionId, 'customer_id' => $data['customer_id'] ?? null]]);
    }

    public function createActivity(Request $request, string $businessId, string $customerId, WorkspaceBusinessAccess $access, F3CustomerRetentionBusinessObject $bo)
    {
        $workspace = $this->authorize($request, $businessId, $access);
        $data = $request->validate([
            'event_type' => ['required', 'string', 'in:NOTE,CONTACT,FOLLOW_UP,COMPLAINT,PROMOTION,OTHER'],
            'channel' => ['nullable', 'string', 'max:32'],
            'source_reference' => ['nullable', 'string', 'max:160'],
            'occurred_at' => ['required', 'date'],
            'amount' => ['nullable', 'numeric', 'min:0'],
            'currency' => ['nullable', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'metadata' => ['nullable', 'array'],
        ]);
        return response()->json(['data' => $bo->addActivityEvent(array_merge($data, [
            'workspace_id' => $workspace, 'business_id' => $businessId, 'customer_id' => $customerId,
            'user_id' => (string) $request->user()->id,
        ]))], 201);
    }

    public function createSegment(Request $request, string $businessId, WorkspaceBusinessAccess $access, F3CustomerRetentionBusinessObject $bo)
    {
        $workspace = $this->authorize($request, $businessId, $access);
        $data = $request->validate([
            'segment_key' => ['required', 'string', 'max:80'],
            'name' => ['required', 'string', 'max:140'],
            'description' => ['nullable', 'string', 'max:4000'],
            'criteria' => ['nullable', 'array'],
        ]);
        return response()->json(['data' => $bo->post(array_merge($data, [
            'workspace_id' => $workspace, 'business_id' => $businessId, 'user_id' => (string) $request->user()->id,
        ]))], 201);
    }

    public function updateSegment(Request $request, string $businessId, string $segmentId, WorkspaceBusinessAccess $access, F3CustomerRetentionBusinessObject $bo)
    {
        $workspace = $this->authorize($request, $businessId, $access);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:140'],
            'description' => ['nullable', 'string', 'max:4000'],
            'criteria' => ['nullable', 'array'],
        ]);
        return response()->json(['data' => $bo->put($segmentId, array_merge($data, [
            'workspace_id' => $workspace, 'business_id' => $businessId, 'user_id' => (string) $request->user()->id,
        ]))]);
    }

    public function deleteSegment(Request $request, string $businessId, string $segmentId, WorkspaceBusinessAccess $access, F3CustomerRetentionBusinessObject $bo)
    {
        $workspace = $this->authorize($request, $businessId, $access);
        $bo->delete(['id' => $segmentId, 'workspace_id' => $workspace, 'business_id' => $businessId]);
        return response()->json(['data' => ['id' => $segmentId, 'active' => false]]);
    }

    public function identityReviews(Request $request, string $businessId, WorkspaceBusinessAccess $access, F3CustomerRetentionBusinessObject $bo)
    {
        $workspace = $this->authorize($request, $businessId, $access);
        $status = $request->validate(['status' => ['nullable', 'in:PENDING,REJECTED,MERGED,REVERSED']])['status'] ?? null;
        return response()->json(['data' => $bo->identityReviews($workspace, $businessId, $status)]);
    }

    public function createIdentityReview(Request $request, string $businessId, WorkspaceBusinessAccess $access, F3CustomerRetentionBusinessObject $bo)
    {
        $workspace = $this->authorize($request, $businessId, $access);
        $data = $request->validate([
            'customer_a_id' => ['required', 'uuid'],
            'customer_b_id' => ['required', 'uuid'],
            'review_note' => ['nullable', 'string', 'max:4000'],
        ]);
        return response()->json(['data' => $bo->createIdentityReview(array_merge($data, [
            'workspace_id' => $workspace, 'business_id' => $businessId, 'user_id' => (string) $request->user()->id,
        ]))], 201);
    }

    public function rejectIdentityReview(Request $request, string $businessId, string $reviewId, WorkspaceBusinessAccess $access, F3CustomerRetentionBusinessObject $bo)
    {
        $workspace = $this->authorize($request, $businessId, $access);
        $bo->rejectIdentityReview($workspace, $businessId, $reviewId, (string) $request->user()->id);
        return response()->json(['data' => ['id' => $reviewId, 'status' => 'REJECTED']]);
    }

    public function mergeIdentity(Request $request, string $businessId, string $reviewId, WorkspaceBusinessAccess $access, F3CustomerRetentionBusinessObject $bo)
    {
        $workspace = $this->authorize($request, $businessId, $access);
        $data = $request->validate([
            'target_customer_id' => ['required', 'uuid'],
            'reason' => ['required', 'string', 'max:500'],
        ]);
        $bo->mergeIdentity($workspace, $businessId, $reviewId, $data['target_customer_id'], (string) $request->user()->id, $data['reason']);
        return response()->json(['data' => ['id' => $reviewId, 'status' => 'MERGED', 'target_customer_id' => $data['target_customer_id']]]);
    }

    public function reverseIdentityMerge(Request $request, string $businessId, string $reviewId, WorkspaceBusinessAccess $access, F3CustomerRetentionBusinessObject $bo)
    {
        $workspace = $this->authorize($request, $businessId, $access);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $bo->reverseIdentityMerge($workspace, $businessId, $reviewId, (string) $request->user()->id, $data['reason']);
        return response()->json(['data' => ['id' => $reviewId, 'status' => 'REVERSED']]);
    }
}
