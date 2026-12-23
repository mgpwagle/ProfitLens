<?php
namespace App\Http\Controllers\Api\V1;
use App\Http\Controllers\Controller;
use App\Http\Workflows\Api\V1\F3CustomerRetentionWorkflowHandler;
use Illuminate\Http\Request;
final class F3CustomerRetentionController extends Controller
{
    public function __construct(private readonly F3CustomerRetentionWorkflowHandler $workflow) {}
    public function dashboard(Request $request,string $businessId) { return $this->workflow->dashboard($request,$businessId); }
    public function assignCustomer(Request $request,string $businessId,string $transactionId) { return $this->workflow->assignCustomer($request,$businessId,$transactionId); }
    public function createSegment(Request $request,string $businessId) { return $this->workflow->createSegment($request,$businessId); }
    public function updateSegment(Request $request,string $businessId,string $segmentId) { return $this->workflow->updateSegment($request,$businessId,$segmentId); }
    public function deleteSegment(Request $request,string $businessId,string $segmentId) { return $this->workflow->deleteSegment($request,$businessId,$segmentId); }
}
