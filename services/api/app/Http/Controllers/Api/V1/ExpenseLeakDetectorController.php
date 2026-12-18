<?php
namespace App\Http\Controllers\Api\V1;
use App\BusinessObjects\Features\F7ExpenseLeakBusinessObject;
use App\Http\Controllers\Controller;
use App\Http\Workflows\Api\V1\F7ExpenseLeakWorkflowHandler;
use App\Services\AuditLogger;
use App\Services\WorkspaceBusinessAccess;
use Illuminate\Http\Request;
final class ExpenseLeakDetectorController extends Controller
{
 public function __construct(private readonly F7ExpenseLeakWorkflowHandler $handler) {}
 public function index(Request $r,string $businessId,WorkspaceBusinessAccess $a,F7ExpenseLeakBusinessObject $bo){return $this->handler->index($r,$businessId,$a,$bo);}
 public function store(Request $r,string $businessId,WorkspaceBusinessAccess $a,F7ExpenseLeakBusinessObject $bo){return $this->handler->store($r,$businessId,$a,$bo);}
 public function importCsv(Request $r,string $businessId,WorkspaceBusinessAccess $a,AuditLogger $audit,F7ExpenseLeakBusinessObject $bo){return $this->handler->importCsv($r,$businessId,$a,$audit,$bo);}
 public function dashboard(Request $r,string $businessId,WorkspaceBusinessAccess $a,F7ExpenseLeakBusinessObject $bo){return $this->handler->dashboard($r,$businessId,$a,$bo);}
 public function alertAction(Request $r,string $businessId,string $alertKey,WorkspaceBusinessAccess $a,AuditLogger $audit,F7ExpenseLeakBusinessObject $bo){return $this->handler->alertAction($r,$businessId,$alertKey,$a,$audit,$bo);}
 public function post(Request $r,string $businessId,string $expenseId,WorkspaceBusinessAccess $a,AuditLogger $audit,F7ExpenseLeakBusinessObject $bo){return $this->handler->post($r,$businessId,$expenseId,$a,$audit,$bo);}
 public function reverse(Request $r,string $businessId,string $expenseId,WorkspaceBusinessAccess $a,AuditLogger $audit,F7ExpenseLeakBusinessObject $bo){return $this->handler->reverse($r,$businessId,$expenseId,$a,$audit,$bo);}
 public function correct(Request $r,string $businessId,string $expenseId,WorkspaceBusinessAccess $a,AuditLogger $audit,F7ExpenseLeakBusinessObject $bo){return $this->handler->correct($r,$businessId,$expenseId,$a,$audit,$bo);}
}
