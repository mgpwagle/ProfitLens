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
  $repo=Mockery::mock(F4CashFlowRepository::class);$repo->shouldReceive('businessExists')->once()->andReturn(true);$repo->shouldNotReceive('createCashTransaction');
  try{(new F4CashFlowBusinessObject($repo))->createTransaction(['workspace_id'=>'w','business_id'=>'b','user_id'=>'u','account_id'=>'a','entry_type'=>'RECEIPT','direction'=>'SIDEWAYS','amount'=>-1,'currency'=>'INR','transaction_date'=>'2026-12-25']);$this->fail('Expected domain validation.');}
  catch(DomainRuleViolation $e){$this->assertSame('F4_INVALID_CASH_TRANSACTION',$e->errorCode);}
 }
 public function test_business_scope_is_checked_before_dashboard_query():void {
  $repo=Mockery::mock(F4CashFlowRepository::class);$repo->shouldReceive('businessExists')->once()->with('w','foreign')->andReturn(false);$repo->shouldNotReceive('dashboard');
  try{(new F4CashFlowBusinessObject($repo))->dashboard('w','foreign',[]);$this->fail('Expected not found.');}
  catch(DomainRuleViolation $e){$this->assertSame(404,$e->httpHint);}
 }
}
