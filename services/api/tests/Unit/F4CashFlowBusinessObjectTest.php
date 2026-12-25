<?php
namespace Tests\Unit;
use App\BusinessObjects\Features\F4CashFlowBusinessObject;
use App\Domain\Exceptions\DomainRuleViolation;
use App\Repositories\F4CashFlowRepository;
use Mockery;
use Tests\TestCase;
final class F4CashFlowBusinessObjectTest extends TestCase {
 public function test_account_creation_is_scoped_and_persists_creator():void {
  $repo=Mockery::mock(F4CashFlowRepository::class);$repo->shouldReceive('businessExists')->once()->with('w','b')->andReturn(true);
  $repo->shouldReceive('createAccount')->once()->with(Mockery::on(fn($d)=>$d['workspace_id']==='w'&&$d['business_id']==='b'&&$d['created_by_user_id']==='u'&&$d['status']==='ACTIVE'))->andReturn((object)['id'=>'a']);
  $this->assertSame('a',(new F4CashFlowBusinessObject($repo))->createAccount(['workspace_id'=>'w','business_id'=>'b','user_id'=>'u','account_code'=>'CASH','account_name'=>'Till','account_type'=>'CASH','currency'=>'INR'])->id);
 }
 public function test_invalid_account_type_is_rejected_before_persistence():void {
  $repo=Mockery::mock(F4CashFlowRepository::class);$repo->shouldReceive('businessExists')->once()->andReturn(true);$repo->shouldNotReceive('createAccount');
  try{(new F4CashFlowBusinessObject($repo))->createAccount(['workspace_id'=>'w','business_id'=>'b','user_id'=>'u','account_code'=>'X','account_name'=>'Bad','account_type'=>'CRYPTO','currency'=>'INR']);$this->fail('Expected domain validation.');}
  catch(DomainRuleViolation $e){$this->assertSame('F4_INVALID_ACCOUNT',$e->errorCode);}
 }
 public function test_cash_transaction_requires_valid_direction_and_positive_amount():void {
  $repo=Mockery::mock(F4CashFlowRepository::class);$repo->shouldReceive('businessExists')->once()->andReturn(true);$repo->shouldNotReceive('createTransaction');
  try{(new F4CashFlowBusinessObject($repo))->createTransaction(['workspace_id'=>'w','business_id'=>'b','user_id'=>'u','account_id'=>'a','entry_type'=>'RECEIPT','direction'=>'SIDEWAYS','amount'=>-1,'currency'=>'INR','transaction_date'=>'2026-12-25']);$this->fail('Expected domain validation.');}
  catch(DomainRuleViolation $e){$this->assertSame('F4_INVALID_CASH_TRANSACTION',$e->errorCode);}
 }
 public function test_business_scope_is_checked_before_dashboard_query():void {
  $repo=Mockery::mock(F4CashFlowRepository::class);$repo->shouldReceive('businessExists')->once()->with('w','foreign')->andReturn(false);$repo->shouldNotReceive('dashboard');
  try{(new F4CashFlowBusinessObject($repo))->dashboard('w','foreign',[]);$this->fail('Expected not found.');}
  catch(DomainRuleViolation $e){$this->assertSame(404,$e->httpHint);}
 }
 public function test_receipt_direction_must_be_incoming():void {
  $repo=Mockery::mock(F4CashFlowRepository::class);
  $repo->shouldReceive('businessExists')->once()->andReturn(true);
  $repo->shouldNotReceive('createTransaction');
  try {
   (new F4CashFlowBusinessObject($repo))->createTransaction([
    'workspace_id'=>'w','business_id'=>'b','user_id'=>'u','account_id'=>'a',
    'entry_type'=>'RECEIPT','direction'=>'OUT','amount'=>10,'currency'=>'INR','transaction_date'=>'2026-12-25',
   ]);
   $this->fail('Expected entry direction validation.');
  } catch (DomainRuleViolation $e) {
   $this->assertSame('F4_INVALID_CASH_TRANSACTION',$e->errorCode);
  }
 }

 public function test_statement_lines_must_reconcile_to_opening_and_closing_balances():void {
  $repo=Mockery::mock(F4CashFlowRepository::class);
  $repo->shouldReceive('businessExists')->once()->andReturn(true);
  $repo->shouldNotReceive('import');
  try {
   (new F4CashFlowBusinessObject($repo))->import([
    'workspace_id'=>'w','business_id'=>'b','account_id'=>'a','content_hash'=>str_repeat('a',64),
    'statement_start'=>'2026-12-01','statement_end'=>'2026-12-31','opening_balance'=>100,
    'closing_balance'=>120,'currency'=>'INR','imported_by_user_id'=>'u',
    'lines'=>[['posted_on'=>'2026-12-10','debit_amount'=>0,'credit_amount'=>10,'running_balance'=>110],
              ['posted_on'=>'2026-12-11','debit_amount'=>0,'credit_amount'=>5,'running_balance'=>115]],
   ]);
   $this->fail('Expected closing balance validation.');
  } catch (DomainRuleViolation $e) {
   $this->assertSame('F4_STATEMENT_BALANCE_MISMATCH',$e->errorCode);
  }
 }


 public function test_forecast_confidence_must_be_between_zero_and_one_hundred():void {
  $repo=Mockery::mock(F4CashFlowRepository::class);
  $repo->shouldReceive('businessExists')->once()->andReturn(true);
  $repo->shouldNotReceive('createForecast');
  try {
   (new F4CashFlowBusinessObject($repo))->createForecast([
    'workspace_id'=>'w','business_id'=>'b','user_id'=>'u','direction'=>'IN','amount'=>100,
    'currency'=>'INR','expected_date'=>'2027-01-01','category'=>'Sales','confidence'=>150,
   ]);
   $this->fail('Expected forecast confidence validation.');
  } catch (DomainRuleViolation $e) {
   $this->assertSame('F4_INVALID_FORECAST',$e->errorCode);
  }
 }


 public function test_transfer_cannot_use_the_same_account_twice():void {
  $repo=Mockery::mock(F4CashFlowRepository::class);
  $repo->shouldReceive('businessExists')->once()->andReturn(true);
  $repo->shouldNotReceive('transfer');
  try {
   (new F4CashFlowBusinessObject($repo))->createTransfer([
    'workspace_id'=>'w','business_id'=>'b','user_id'=>'u','from_account_id'=>'a',
    'to_account_id'=>'a','amount'=>50,'currency'=>'INR','transaction_date'=>'2026-12-25',
    'idempotency_key'=>'00000000-0000-4000-8000-000000000001',
   ]);
   $this->fail('Expected transfer validation.');
  } catch (DomainRuleViolation $e) {
   $this->assertSame('F4_INVALID_TRANSFER',$e->errorCode);
  }
 }


 public function test_due_date_rejects_impossible_calendar_date():void {
  $repo=Mockery::mock(F4CashFlowRepository::class);
  $repo->shouldReceive('businessExists')->once()->andReturn(true);
  $repo->shouldNotReceive('setInvoiceDueDate');
  try {
   (new F4CashFlowBusinessObject($repo))->setInvoiceDueDate('w','b','invoice','2026-02-31');
   $this->fail('Expected invalid due date validation.');
  } catch (DomainRuleViolation $e) {
   $this->assertSame('F4_INVALID_DUE_DATE',$e->errorCode);
  }
 }

}
