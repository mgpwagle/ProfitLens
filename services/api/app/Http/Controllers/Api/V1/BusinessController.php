<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BusinessController extends Controller
{
    public function index(Request $request)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $membership = $request->attributes->get('workspace_membership');
        $query = DB::table('businesses')->where('workspace_id', $workspaceId);

        if (! in_array(strtoupper((string) $membership->role_key), ['OWNER', 'ADMIN'], true)) {
            $query->whereExists(function ($subquery) use ($workspaceId, $request): void {
                $subquery->selectRaw('1')->from('workspace_business_access')
                    ->whereColumn('workspace_business_access.business_id', 'businesses.id')
                    ->where('workspace_business_access.workspace_id', $workspaceId)
                    ->where('workspace_business_access.user_id', $request->user()->id);
            });
        }

        $businesses = $query->orderBy('legal_name')
            ->get(['id', 'business_code', 'legal_name', 'timezone_name', 'status']);

        return response()->json(['data' => $businesses]);
    }
}
