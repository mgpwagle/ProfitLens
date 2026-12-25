<?php
namespace App\Http\Controllers\Api\V1;
use App\Http\Controllers\Controller;
use App\Http\Workflows\Api\V1\F4CashFlowWorkflowHandler;
use App\BusinessObjects\Features\F4CashFlowBusinessObject;
use App\Services\WorkspaceBusinessAccess;
use Illuminate\Http\Request;
final class F4CashFlowController extends Controller {
 public function __construct(private readonly F4CashFlowWorkflowHandler $w,private readonly F4CashFlowBusinessObject $o){}
 public function dashboard(Request $r,string $b,WorkspaceBusinessAccess $a){return $this->w->dashboard($r,$b,$a,$this->o);}
 public function accounts(Request $r,string $b,WorkspaceBusinessAccess $a){return $this->w->accounts($r,$b,$a,$this->o);}
 public function createAccount(Request $r,string $b,WorkspaceBusinessAccess $a){return $this->w->createAccount($r,$b,$a,$this->o);}
 public function transactions(Request $r,string $b,WorkspaceBusinessAccess $a){return $this->w->transactions($r,$b,$a,$this->o);}
 public function createTransaction(Request $r,string $b,WorkspaceBusinessAccess $a){return $this->w->createTransaction($r,$b,$a,$this->o);}
 public function importStatement(Request $r,string $b,WorkspaceBusinessAccess $a){return $this->w->import($r,$b,$a,$this->o);}
 public function reconcile(Request $r,string $b,string $s,WorkspaceBusinessAccess $a){return $this->w->reconcile($r,$b,$s,$a,$this->o);}
}
