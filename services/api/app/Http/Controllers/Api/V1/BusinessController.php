<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BusinessController extends Controller
{
    public function index(Request $request, WorkspaceBusinessAccess $access)
    {
        $businesses = DB::table('businesses')
            ->where('workspace_id', $request->attributes->get('workspace_id'))
            ->orderBy('legal_name')
            ->get(['id', 'business_code', 'legal_name', 'timezone_name', 'status']);

        return response()->json(['data' => $businesses]);
    }
}
