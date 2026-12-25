<?php
namespace App\BusinessObjects\Features;
use App\Repositories\F4CashFlowRepository;
use App\Domain\Exceptions\DomainRuleViolation;
use Illuminate\Support\Str;
final class F4CashFlowBusinessObject {
 public function __construct(private readonly F4CashFlowRepository $repo){}
 public function tableNames():array{return['f4_financial_accounts','f4_cash_transactions','f4_bank_statement_imports','f4_bank_statement_lines','f4_reconciliation_matches','business_payments','business_payment_allocations'];}
 private function scope(string $w,string $b):void{if(!$this->repo->businessExists($w,$b))throw new DomainRuleViolation('Business not found.',404,'F4_BUSINESS_NOT_FOUND');}
 public function accounts(string $w,string $b):array{$this->scope($w,$b);return $this->repo->accounts($w,$b);}
 public function dashboard(string $w,string $b,array $f):array{$this->scope($w,$b);return $this->repo->dashboard($w,$b,$f);}
 public function transactions(string $w,string $b,array $f):array{$this->scope($w,$b);return $this->repo->transactions($w,$b,$f);}
 public function createAccount(array $d):object{$this->scope($d['workspace_id'],$d['business_id']);if(!in_array($d['account_type'],['CASH','BANK','WALLET','OTHER'],true)||trim($d['account_code'])===''||trim($d['account_name'])==='')throw new DomainRuleViolation('Invalid financial account details.',422,'F4_INVALID_ACCOUNT');$d['status']='ACTIVE';$d['created_by_user_id']=$d['user_id'];unset($d['user_id']);try{return $this->repo->createAccount($d);}catch(\Illuminate\Database\QueryException){throw new DomainRuleViolation('Account code already exists.',409,'F4_DUPLICATE_ACCOUNT');}}
 public function createTransaction(array $d):object{$this->scope($d['workspace_id'],$d['business_id']);if(!in_array($d['entry_type'],['RECEIPT','PAYMENT','TRANSFER_IN','TRANSFER_OUT','ADJUSTMENT'],true)||!in_array($d['direction'],['IN','OUT'],true)||(float)$d['amount']<=0||!preg_match('/^[A-Z]{3}$/',$d['currency']))throw new DomainRuleViolation('Invalid cash transaction.',422,'F4_INVALID_CASH_TRANSACTION');$d['idempotency_key']=$d['idempotency_key']??(string)Str::uuid();$d['created_by_user_id']=$d['user_id'];unset($d['user_id']);try{return $this->repo->createTransaction($d);}catch(\DomainException $e){throw new DomainRuleViolation($e->getMessage(),409,'F4_CASH_TRANSACTION_REJECTED');}}
 public function import(array $d):object{$this->scope($d['workspace_id'],$d['business_id']);if($d['statement_start']>$d['statement_end'])throw new DomainRuleViolation('Invalid statement period.',422,'F4_INVALID_PERIOD');$lines=$d['lines'];unset($d['lines']);foreach($lines as $l)if((float)($l['debit_amount']??0)<0||(float)($l['credit_amount']??0)<0||((float)($l['debit_amount']??0)>0&&(float)($l['credit_amount']??0)>0))throw new DomainRuleViolation('Invalid debit/credit line.',422,'F4_INVALID_LINE');try{return $this->repo->import($d,$lines);}catch(\DomainException $e){throw new DomainRuleViolation($e->getMessage(),409,'F4_IMPORT_REJECTED');}}
 public function reconcile(string $w,string $b,string $s,string $l,string $c,string $u):object{$this->scope($w,$b);try{return $this->repo->reconcile($w,$b,$s,$l,$c,$u);}catch(\DomainException $e){throw new DomainRuleViolation($e->getMessage(),409,'F4_RECONCILIATION_REJECTED');}}
}
