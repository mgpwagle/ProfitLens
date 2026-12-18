<?php

namespace App\Http\Controllers\Api\V1;

use App\BusinessObjects\Features\SalesReturnBusinessObject;
use App\Domain\Exceptions\SalesReturnRuleViolation;
use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\WorkspaceBusinessAccess;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class SalesReturnController extends Controller
{
    public function store(
        Request $request,
        string $businessId,
        string $transactionId,
        WorkspaceBusinessAccess $businessAccess,
        AuditLogger $audit,
        SalesReturnBusinessObject $bo
    ) {
        $context = $this->context($request, $businessId, $businessAccess);
        $data = $request->validate([
            'idempotency_key' => ['required', 'uuid'],
            'return_date' => ['required', 'date_format:Y-m-d'],
            'reference' => ['nullable', 'string', 'max:100'],
            'reason' => ['nullable', 'string', 'max:500'],
            'lines' => ['required', 'array', 'min:1', 'max:500'],
            'lines.*.fulfilment_line_id' => ['required', 'uuid', 'distinct'],
            'lines.*.quantity_returned' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
        ]);

        try {
            $result = $bo->store($context['workspace_id'], $businessId, $context['branch_id'], $transactionId, $context['user_id'], $data, $audit);
            return response()->json(['data' => $result['data']], $result['status']);
        } catch (SalesReturnRuleViolation $exception) {
            return $this->domainError($exception);
        }
    }

    public function reverse(
        Request $request,
        string $businessId,
        string $returnId,
        WorkspaceBusinessAccess $businessAccess,
        AuditLogger $audit,
        SalesReturnBusinessObject $bo
    ) {
        $context = $this->context($request, $businessId, $businessAccess);
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        try {
            $result = $bo->reverse($context['workspace_id'], $businessId, $context['branch_id'], $returnId, $context['user_id'], $data['reason'], $audit);
            return response()->json(['data' => $result['data']], $result['status']);
        } catch (SalesReturnRuleViolation $exception) {
            return $this->domainError($exception);
        }
    }

    public function index(
        Request $request,
        string $businessId,
        string $transactionId,
        WorkspaceBusinessAccess $businessAccess,
        SalesReturnBusinessObject $bo
    ) {
        $context = $this->context($request, $businessId, $businessAccess);
        try {
            return response()->json($bo->index($context['workspace_id'], $businessId, $context['branch_id'], $transactionId));
        } catch (SalesReturnRuleViolation $exception) {
            return $this->domainError($exception);
        }
    }

    private function context(Request $request, string $businessId, WorkspaceBusinessAccess $businessAccess): array
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $user = $request->user();
        $membership = $request->attributes->get('workspace_membership');
        if ($workspaceId === '' || $user === null || $membership === null
            || ! $businessAccess->allows($workspaceId, (string) $user->id, (string) $membership->role_key, $businessId)) {
            abort(404);
        }

        $branchId = $request->attributes->get('branch_id');
        if (is_string($branchId) && $branchId !== ''
            && ! $businessAccess->allowsBranch($workspaceId, (string) $user->id, (string) $membership->role_key, $businessId, $branchId)) {
            abort(404);
        }

        return ['workspace_id' => $workspaceId, 'user_id' => (string) $user->id, 'branch_id' => is_string($branchId) ? $branchId : null];
    }

    private function domainError(SalesReturnRuleViolation $exception)
    {
        if ($exception->errors !== []) {
            return response()->json(['error' => [
                'code' => $exception->errorCode,
                'message' => $exception->getMessage(),
                'details' => $exception->errors,
            ]], $exception->httpHint);
        }
        return response()->json(['error' => [
            'code' => $exception->errorCode,
            'message' => $exception->getMessage(),
        ]], $exception->httpHint);
    }
}
