<?php

namespace App\Http\Controllers\Api\V1;

use App\BusinessObjects\Features\F3CustomerRetentionBusinessObject;
use App\Http\Controllers\Controller;
use App\Http\Workflows\Api\V1\F3CustomerRetentionWorkflowHandler;
use App\Services\WorkspaceBusinessAccess;
use Illuminate\Http\Request;

final class F3CustomerRetentionController extends Controller
{
    public function __construct(private readonly F3CustomerRetentionWorkflowHandler $workflow) {}

    public function dashboard(Request $request, string $businessId, WorkspaceBusinessAccess $access, F3CustomerRetentionBusinessObject $bo)
    { return $this->workflow->dashboard($request, $businessId, $access, $bo); }

    public function customerDetail(Request $request, string $businessId, string $customerId, WorkspaceBusinessAccess $access, F3CustomerRetentionBusinessObject $bo)
    { return $this->workflow->customerDetail($request, $businessId, $customerId, $access, $bo); }

    public function assignCustomer(Request $request, string $businessId, string $transactionId, WorkspaceBusinessAccess $access, F3CustomerRetentionBusinessObject $bo)
    { return $this->workflow->assignCustomer($request, $businessId, $transactionId, $access, $bo); }

    public function createActivity(Request $request, string $businessId, string $customerId, WorkspaceBusinessAccess $access, F3CustomerRetentionBusinessObject $bo)
    { return $this->workflow->createActivity($request, $businessId, $customerId, $access, $bo); }

    public function createSegment(Request $request, string $businessId, WorkspaceBusinessAccess $access, F3CustomerRetentionBusinessObject $bo)
    { return $this->workflow->createSegment($request, $businessId, $access, $bo); }

    public function updateSegment(Request $request, string $businessId, string $segmentId, WorkspaceBusinessAccess $access, F3CustomerRetentionBusinessObject $bo)
    { return $this->workflow->updateSegment($request, $businessId, $segmentId, $access, $bo); }

    public function deleteSegment(Request $request, string $businessId, string $segmentId, WorkspaceBusinessAccess $access, F3CustomerRetentionBusinessObject $bo)
    { return $this->workflow->deleteSegment($request, $businessId, $segmentId, $access, $bo); }

    public function identityReviews(Request $request, string $businessId, WorkspaceBusinessAccess $access, F3CustomerRetentionBusinessObject $bo)
    { return $this->workflow->identityReviews($request, $businessId, $access, $bo); }

    public function createIdentityReview(Request $request, string $businessId, WorkspaceBusinessAccess $access, F3CustomerRetentionBusinessObject $bo)
    { return $this->workflow->createIdentityReview($request, $businessId, $access, $bo); }

    public function rejectIdentityReview(Request $request, string $businessId, string $reviewId, WorkspaceBusinessAccess $access, F3CustomerRetentionBusinessObject $bo)
    { return $this->workflow->rejectIdentityReview($request, $businessId, $reviewId, $access, $bo); }

    public function mergeIdentity(Request $request, string $businessId, string $reviewId, WorkspaceBusinessAccess $access, F3CustomerRetentionBusinessObject $bo)
    { return $this->workflow->mergeIdentity($request, $businessId, $reviewId, $access, $bo); }

    public function reverseIdentityMerge(Request $request, string $businessId, string $reviewId, WorkspaceBusinessAccess $access, F3CustomerRetentionBusinessObject $bo)
    { return $this->workflow->reverseIdentityMerge($request, $businessId, $reviewId, $access, $bo); }
}
