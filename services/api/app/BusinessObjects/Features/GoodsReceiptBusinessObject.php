<?php

namespace App\BusinessObjects\Features;

use App\Domain\Exceptions\GoodsReceiptRuleViolation;
use App\Repositories\GoodsReceiptRepository;
use App\Services\AuditLogger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Str;

final class GoodsReceiptBusinessObject
{
    public function __construct(private readonly GoodsReceiptRepository $repository) {}

    private function invalid(string $message,string $field='receipt'): never { throw new GoodsReceiptRuleViolation($message,422,[$field=>[$message]],'VALIDATION_FAILED'); }

    public function store(string $workspaceId,string $businessId,string $transactionId,string $userId,array $data,AuditLogger $audit): array
    {
        if(!$this->repository->activeBusiness($workspaceId,$businessId)) throw new GoodsReceiptRuleViolation('The business was not found.',404,[],'NOT_FOUND');
        $newId=(string)Str::uuid();
        $receipt=$this->repository->transaction(function() use($workspaceId,$businessId,$transactionId,$userId,$data,$audit,$newId): object {
            $purchase=$this->repository->lockPurchase($workspaceId,$businessId,$transactionId);
            if($purchase===null) throw new GoodsReceiptRuleViolation('The purchase transaction was not found.',404,[],'NOT_FOUND');
            if($purchase->transaction_type!=='PURCHASE') $this->invalid('Goods receipts can only be created from purchase transactions.','transaction');
            $existing=$this->repository->receiptByKey($workspaceId,$data['idempotency_key'],true);
            if($existing!==null) {
                if($existing->business_id!==$businessId || $existing->purchase_transaction_id!==$transactionId) $this->invalid('This idempotency key has already been used for another receipt.','idempotency_key');
                return $existing;
            }
            $ids=array_column($data['lines'],'transaction_line_id');
            $sources=$this->repository->lockSourceLines($workspaceId,$transactionId,$ids);
            if($sources->count()!==count($data['lines'])) $this->invalid('Every source line must belong to the selected purchase transaction.','lines');
            $productIds=array_values(array_unique(array_column($data['lines'],'product_id'))); sort($productIds);
            $this->repository->lockProducts($workspaceId,$businessId,$productIds);
            $this->repository->createReceipt(['id'=>$newId,'workspace_id'=>$workspaceId,'business_id'=>$businessId,'purchase_transaction_id'=>$transactionId,'idempotency_key'=>$data['idempotency_key'],'received_date'=>$data['received_date'],'reference'=>$data['reference']??null,'status'=>'POSTED','received_by_user_id'=>$userId,'created_at'=>now()]);
            foreach($data['lines'] as $i=>$line) {
                $source=$sources->get($line['transaction_line_id']);
                if(!empty($source->product_id) && $source->product_id!==$line['product_id']) $this->invalid('The selected product must match the product on the original purchase invoice line.',"lines.{$i}.product_id");
                $product=$this->repository->activeProduct($workspaceId,$businessId,$line['product_id']);
                if($product===null) $this->invalid('The product is not active in this business.',"lines.{$i}.product_id");
                $unit=trim((string)$source->unit);
                if($unit==='') $this->invalid('A purchase unit is required before receiving stock.',"lines.{$i}.transaction_line_id");
                $unitRecord=$this->repository->unitByCode($workspaceId,$unit);
                if($unitRecord===null) $this->invalid('The purchase unit is not configured in this workspace.',"lines.{$i}.transaction_line_id");
                $conversionId=null; $factor=BigDecimal::of('1');
                if($unitRecord->id!==$product->base_unit_id) {
                    $conversion=$this->repository->confirmedConversion($workspaceId,$businessId,$product->id,$unitRecord->id,$product->base_unit_id);
                    if($conversion===null) $this->invalid('Confirm a purchase-unit to base-unit conversion for this product before receiving it.',"lines.{$i}.product_id");
                    $conversionId=$conversion->id; $factor=BigDecimal::of((string)$conversion->conversion_factor);
                }
                $incoming=BigDecimal::of((string)$line['quantity_received']);
                $already=BigDecimal::of($this->repository->receivedQuantity($workspaceId,(string)$source->id));
                $ordered=BigDecimal::of((string)$source->quantity);
                $base=$incoming->multipliedBy($factor)->toScale(4,RoundingMode::HALF_UP);
                if($incoming->isGreaterThan($ordered->minus($already))) $this->invalid('Received quantity exceeds the outstanding purchase quantity.',"lines.{$i}.quantity_received");
                $lineId=(string)Str::uuid();
                $this->repository->createLine(['id'=>$lineId,'workspace_id'=>$workspaceId,'receipt_id'=>$newId,'source_transaction_line_id'=>$source->id,'product_id'=>$product->id,'quantity_received'=>$incoming->toScale(4,RoundingMode::HALF_UP)->__toString(),'quantity_base'=>$base->__toString(),'unit_conversion_id'=>$conversionId,'created_at'=>now()]);
                $lineValue=BigDecimal::of((string)$source->line_total); $subtotal=BigDecimal::of((string)$purchase->subtotal); $discount=BigDecimal::of((string)$purchase->discount_total);
                $discountShare=$subtotal->isGreaterThan(BigDecimal::zero())?$discount->multipliedBy($lineValue)->dividedBy($subtotal,6,RoundingMode::HALF_UP):BigDecimal::zero();
                $unitCost=$lineValue->minus($discountShare)->dividedBy(BigDecimal::of((string)$source->quantity),6,RoundingMode::HALF_UP)->dividedBy($factor,6,RoundingMode::HALF_UP);
                $extended=$unitCost->multipliedBy($base)->toScale(2,RoundingMode::HALF_UP);
                $this->repository->createMovement(['id'=>(string)Str::uuid(),'workspace_id'=>$workspaceId,'business_id'=>$businessId,'product_id'=>$product->id,'goods_receipt_line_id'=>$lineId,'movement_type'=>'PURCHASE_RECEIPT','quantity_delta'=>$base->__toString(),'unit_cost_base'=>$unitCost->toScale(6,RoundingMode::HALF_UP)->__toString(),'extended_cost'=>$extended->__toString(),'cost_status'=>'VERIFIED','movement_date'=>$data['received_date'],'created_by_user_id'=>$userId,'created_at'=>now()]);
            }
            $audit->record('GOODS_RECEIPT_POSTED',$workspaceId,$userId,['business_id'=>$businessId,'purchase_transaction_id'=>$transactionId,'goods_receipt_id'=>$newId,'line_count'=>count($data['lines'])]);
            return (object)['id'=>$newId,'status'=>'POSTED','business_id'=>$businessId,'purchase_transaction_id'=>$transactionId,'received_date'=>$data['received_date']];
        });
        if($receipt->business_id!==$businessId || $receipt->purchase_transaction_id!==$transactionId) $this->invalid('This idempotency key has already been used for another receipt.','idempotency_key');
        $replay=$receipt->id!==$newId;
        return ['data'=>['id'=>$receipt->id,'status'=>$receipt->status,'purchase_transaction_id'=>$receipt->purchase_transaction_id,'received_date'=>$receipt->received_date,'idempotent_replay'=>$replay],'status'=>$replay?200:201];
    }

    public function reverse(string $workspaceId,string $businessId,string $receiptId,string $userId,string $reason,AuditLogger $audit): array
    {
        return $this->repository->transaction(function() use($workspaceId,$businessId,$receiptId,$userId,$reason,$audit): array {
            $receipt=$this->repository->findReceipt($workspaceId,$businessId,$receiptId);
            if($receipt===null) throw new GoodsReceiptRuleViolation('The goods receipt was not found.',404,[],'NOT_FOUND');
            if($receipt->status==='REVERSED') return ['data'=>['id'=>$receiptId,'status'=>'REVERSED','already_reversed'=>true],'status'=>200];
            if($receipt->status!=='POSTED') throw new GoodsReceiptRuleViolation('Only a posted goods receipt can be reversed.',409,[],'INVALID_STATE');
            $lines=$this->repository->receiptLines($workspaceId,$receiptId);
            $products=$lines->pluck('product_id')->unique()->sort()->values()->all();
            $this->repository->lockProducts($workspaceId,$businessId,$products);
            foreach($lines as $line) {
                $movement=$this->repository->originalMovement($workspaceId,(string)$line->id);
                if($movement===null) throw new GoodsReceiptRuleViolation('The original stock movement is missing.',409,[],'MISSING_MOVEMENT');
                $onHand=BigDecimal::of($this->repository->onHand($workspaceId,$businessId,(string)$line->product_id));
                $quantity=BigDecimal::of((string)$movement->quantity_delta);
                if($onHand->isLessThan($quantity)) $this->invalid('This receipt cannot be reversed because some received stock has already been consumed or adjusted.','receipt');
                $this->repository->createMovement(['id'=>(string)Str::uuid(),'workspace_id'=>$workspaceId,'business_id'=>$businessId,'product_id'=>$line->product_id,'goods_receipt_line_id'=>null,'reversal_of_movement_id'=>$movement->id,'movement_type'=>'PURCHASE_RECEIPT_REVERSAL','quantity_delta'=>$quantity->negated()->toScale(4,RoundingMode::HALF_UP)->__toString(),'unit_cost_base'=>$movement->unit_cost_base,'extended_cost'=>$movement->extended_cost===null?null:BigDecimal::of((string)$movement->extended_cost)->negated()->toScale(2,RoundingMode::HALF_UP)->__toString(),'cost_status'=>$movement->cost_status??'UNAVAILABLE','movement_date'=>now()->toDateString(),'created_by_user_id'=>$userId,'created_at'=>now()]);
            }
            $this->repository->markReversed($workspaceId,$businessId,$receiptId,$userId,$reason);
            $audit->record('GOODS_RECEIPT_REVERSED',$workspaceId,$userId,['business_id'=>$businessId,'goods_receipt_id'=>$receiptId,'reason'=>$reason]);
            return ['data'=>['id'=>$receiptId,'status'=>'REVERSED','already_reversed'=>false],'status'=>200];
        });
    }

    public function businessIsActive(string $workspaceId,string $businessId): bool { return $this->repository->activeBusiness($workspaceId,$businessId); }
    public function movements(string $workspaceId,string $businessId,array $filters): object { return $this->repository->movementsQuery($workspaceId,$businessId,$filters)->paginate((int)($filters['per_page']??25),['inventory_movements.id','inventory_movements.product_id','inventory_movements.movement_type','inventory_movements.quantity_delta','inventory_movements.movement_date','inventory_movements.goods_receipt_line_id','inventory_movements.reversal_of_movement_id','inventory_movements.created_at','products.sku','products.name']); }
    public function stock(string $workspaceId,string $businessId): array { return $this->repository->stockRows($workspaceId,$businessId)->map(static fn($r)=>['product_id'=>$r->product_id,'sku'=>$r->sku,'name'=>$r->name,'base_unit_id'=>$r->base_unit_id,'base_unit_code'=>$r->base_unit_code,'quantity_on_hand'=>BigDecimal::of((string)$r->quantity_on_hand)->toScale(4,RoundingMode::HALF_UP)->__toString()])->all(); }
}
