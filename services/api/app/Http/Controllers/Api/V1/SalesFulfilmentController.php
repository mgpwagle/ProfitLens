<?php

namespace App\Http\Controllers\Api\V1;

use App\BusinessObjects\Features\SalesFulfilmentBusinessObject;
use App\Domain\Exceptions\SalesFulfilmentRuleViolation;
use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\WorkspaceBusinessAccess;
use Illuminate\Http\Request;

final class SalesFulfilmentController extends Controller
{
    public function store(
        Request $request,
        string $businessId,
        string $transactionId,
        WorkspaceBusinessAccess $businessAccess,
        AuditLogger $audit,
        SalesFulfilmentBusinessObject $bo
    ) {
        $context = $this->context($request, $businessId, $businessAccess);
        $data = $request->validate([
            'idempotency_key' => ['required', 'uuid'],
            'fulfilled_date' => ['required', 'date_format:Y-m-d'],
            'reference' => ['nullable', 'string', 'max:100'],
            'lines' => ['required', 'array', 'min:1', 'max:500'],
            'lines.*.transaction_line_id' => ['required', 'uuid', 'distinct'],
            'lines.*.product_id' => ['required', 'uuid'],
            'lines.*.quantity_fulfilled' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
        ]);

        try {
            $result = $bo->store($context['workspace_id'], $businessId, $transactionId, $context['user_id'], $data, $audit);
            return response()->json(['data' => $result['data']], $result['status']);
        } catch (SalesFulfilmentRuleViolation $exception) {
            return $this->domainError($exception);
        }
    }

    public function reverse(
        Request $request,
        string $businessId,
        string $fulfilmentId,
        WorkspaceBusinessAccess $businessAccess,
        AuditLogger $audit,
        SalesFulfilmentBusinessObject $bo
    ) {
        $context = $this->context($request, $businessId, $businessAccess);
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        try {
            $result = $bo->reverse($context['workspace_id'], $businessId, $fulfilmentId, $context['user_id'], $data['reason'], $audit);
            return response()->json(['data' => $result['data']], $result['status']);
        } catch (SalesFulfilmentRuleViolation $exception) {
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

        return ['workspace_id' => $workspaceId, 'user_id' => (string) $user->id];
    }

    private function domainError(SalesFulfilmentRuleViolation $exception)
    {
        $error = ['code' => $exception->errorCode, 'message' => $exception->getMessage()];
        if ($exception->errors !== []) $error['details'] = $exception->errors;
        return response()->json(['error' => $error], $exception->httpHint);
    }
}
