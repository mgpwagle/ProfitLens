<?php
namespace App\Http\Workflows\Api\V1;
use App\BusinessObjects\Features\SupplierPriceBusinessObject;
use App\Services\WorkspaceBusinessAccess;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Carbon;
final class SupplierPriceWorkflowHandler
{
    public function history(Request $request,string $businessId,string $productId,WorkspaceBusinessAccess $access,SupplierPriceBusinessObject $prices)
    {
        $workspaceId=(string)$request->attributes->get('workspace_id');$membership=$request->attributes->get('workspace_membership');
        abort_unless($membership!==null && $access->allows($workspaceId,(string)$request->user()->id,(string)$membership->role_key,$businessId),404);
        return response()->json(['data'=>$prices->get(['workspace_id'=>$workspaceId,'business_id'=>$businessId,'product_id'=>$productId])]);
    }
    public function store(Request $request,string $businessId,string $productId,WorkspaceBusinessAccess $access,SupplierPriceBusinessObject $prices)
    {
        $workspaceId=(string)$request->attributes->get('workspace_id');$membership=$request->attributes->get('workspace_membership');
        abort_unless($membership!==null && $access->allows($workspaceId,(string)$request->user()->id,(string)$membership->role_key,$businessId),404);
        $request->merge(['currency'=>strtoupper(trim((string)$request->input('currency')))]);
        $data=$request->validate([
            'supplier_id'=>['required','string','size:36'],'unit_id'=>['required','string','size:36'],
            'quoted_price'=>['required','string','numeric','regex:/^(?:0|[1-9][0-9]{0,11})(?:\.[0-9]{1,4})?$/','gt:0'],
            'quantity'=>['nullable','string','numeric','regex:/^(?:0|[1-9][0-9]{0,11})(?:\.[0-9]{1,4})?$/','gt:0'],
            'pack_size'=>['nullable','string','numeric','regex:/^(?:0|[1-9][0-9]{0,11})(?:\.[0-9]{1,4})?$/','gt:0'],
            'discount_per_unit'=>['nullable','string','numeric','regex:/^(?:0|[1-9][0-9]{0,11})(?:\.[0-9]{1,4})?$/','gte:0'],
            'currency'=>['required','string','size:3','regex:/^[A-Z]{3}$/'],'tax_inclusive'=>['required','boolean'],
            'source_file_id'=>['nullable','string','size:36',Rule::exists('workspace_files','id')->where('workspace_id',$workspaceId)],
            'source_row_number'=>['nullable','integer','min:1','max:1000000'],'observed_at'=>['required','date'],
        ]);
        $result=$prices->post(array_merge($data,['workspace_id'=>$workspaceId,'business_id'=>$businessId,'user_id'=>(string)$request->user()->id,'product_id'=>$productId]));
        return response()->json(['data'=>$result],($result['idempotent_replay']??false)?200:201);
    }
}
