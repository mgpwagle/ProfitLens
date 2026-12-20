<?php

namespace App\BusinessObjects\Features;

use App\Domain\Exceptions\SalesFulfilmentRuleViolation;
use App\Repositories\SalesFulfilmentRepository;
use App\Services\AuditLogger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Str;

final class SalesFulfilmentBusinessObject
{
    public function __construct(private readonly SalesFulfilmentRepository $repository) {}

    public function store(string $workspaceId,string $businessId,string $transactionId,string $userId,array $data,AuditLogger $audit): array
    {
        if (!$this->repository->activeBusiness($workspaceId,$businessId)) throw new SalesFulfilmentRuleViolation('The business was not found.',404,[],'NOT_FOUND');
        $newId=(string) Str::uuid();
        $record=$this->repository->transaction(function() use($workspaceId,$businessId,$transactionId,$userId,$data,$audit,$newId): object {
            $sale=$this->repository->lockSale($workspaceId,$businessId,$transactionId);
            if($sale===null) throw new SalesFulfilmentRuleViolation('The sales invoice was not found.',404,[],'NOT_FOUND');
            if($sale->transaction_type!=='SALE') throw new SalesFulfilmentRuleViolation('Stock can only be fulfilled against sales transactions.',422,['transaction'=>['Stock can only be fulfilled against sales transactions.']],'VALIDATION_FAILED');

            $existing=$this->repository->lockByKey($workspaceId,$data['idempotency_key']);
            if($existing!==null) {
                if($existing->business_id!==$businessId || $existing->sales_transaction_id!==$transactionId) throw new SalesFulfilmentRuleViolation('This idempotency key has already been used for another fulfilment.',422,['idempotency_key'=>['This idempotency key has already been used for another fulfilment.']],'VALIDATION_FAILED');
                return $existing;
            }

            $ids=array_column($data['lines'],'transaction_line_id');
            $sourceLines=$this->repository->lockSourceLines($workspaceId,$transactionId,$ids);
            if($sourceLines->count()!==count($data['lines'])) throw new SalesFulfilmentRuleViolation('Every source line must belong to the selected sales transaction.',422,['lines'=>['Every source line must belong to the selected sales transaction.']],'VALIDATION_FAILED');
            $productIds=array_values(array_unique(array_column($data['lines'],'product_id'))); sort($productIds);
            $this->repository->lockProducts($workspaceId,$businessId,$productIds);

            $prepared=[]; $requestedByProduct=[];
            foreach($data['lines'] as $index=>$line) {
                $source=$sourceLines->get($line['transaction_line_id']);
                if(isset($source->product_id) && $source->product_id!==null && $source->product_id!==$line['product_id']) throw new SalesFulfilmentRuleViolation('The selected product must match the product on the original sales invoice line.',422,["lines.{$index}.product_id"=>['The selected product must match the product on the original sales invoice line.']],'VALIDATION_FAILED');
                $product=$this->repository->activeProduct($workspaceId,$businessId,$line['product_id']);
                if($product===null) throw new SalesFulfilmentRuleViolation('The product is not active in this business.',422,["lines.{$index}.product_id"=>['The product is not active in this business.']],'VALIDATION_FAILED');
                $unit=trim((string)$source->unit);
                if($unit==='') throw new SalesFulfilmentRuleViolation('A sales unit is required before fulfilling stock.',422,["lines.{$index}.transaction_line_id"=>['A sales unit is required before fulfilling stock.']],'VALIDATION_FAILED');
                $unitRecord=$this->repository->unit($workspaceId,$unit);
                if($unitRecord===null) throw new SalesFulfilmentRuleViolation('The sales unit is not configured in this workspace.',422,["lines.{$index}.transaction_line_id"=>['The sales unit is not configured in this workspace.']],'VALIDATION_FAILED');
                $conversionId=null; $factor=BigDecimal::of('1');
                if($unitRecord->id!==$product->base_unit_id) {
                    $conversion=$this->repository->confirmedConversion($workspaceId,$businessId,$product->id,$unitRecord->id,$product->base_unit_id);
                    if($conversion===null) throw new SalesFulfilmentRuleViolation('Confirm a sales-unit to base-unit conversion for this product before fulfilling it.',422,["lines.{$index}.product_id"=>['Confirm a sales-unit to base-unit conversion for this product before fulfilling it.']],'VALIDATION_FAILED');
                    $conversionId=$conversion->id; $factor=BigDecimal::of((string)$conversion->conversion_factor);
                }
                $quantity=BigDecimal::of((string)$line['quantity_fulfilled']);
                $base=$quantity->multipliedBy($factor)->toScale(4,RoundingMode::HALF_UP);
                $previous=BigDecimal::of($this->repository->fulfilledQuantity($workspaceId,(string)$source->id));
                $remaining=BigDecimal::of((string)$source->quantity)->minus($previous);
                if($quantity->isGreaterThan($remaining)) throw new SalesFulfilmentRuleViolation('Fulfilled quantity exceeds the outstanding sales quantity.',422,["lines.{$index}.quantity_fulfilled"=>['Fulfilled quantity exceeds the outstanding sales quantity.']],'VALIDATION_FAILED');
                $prepared[]=['source'=>$source,'product_id'=>$product->id,'quantity'=>$quantity->toScale(4,RoundingMode::HALF_UP),'base'=>$base,'conversion_id'=>$conversionId];
                $requestedByProduct[$product->id]=isset($requestedByProduct[$product->id])?$requestedByProduct[$product->id]->plus($base):$base;
            }
            foreach($requestedByProduct as $productId=>$requested) {
                if(BigDecimal::of($this->repository->onHand($workspaceId,$businessId,(string)$productId))->isLessThan($requested)) throw new SalesFulfilmentRuleViolation('Insufficient available stock for one or more products.',422,['lines'=>['Insufficient available stock for one or more products.']],'VALIDATION_FAILED');
            }

            $this->repository->createFulfilment([
                'id'=>$newId,'workspace_id'=>$workspaceId,'business_id'=>$businessId,'sales_transaction_id'=>$transactionId,
                'idempotency_key'=>$data['idempotency_key'],'fulfilled_date'=>$data['fulfilled_date'],'reference'=>$data['reference']??null,
                'status'=>'POSTED','fulfilled_by_user_id'=>$userId,'created_at'=>now(),
            ]);
            foreach($prepared as $line) {
                $lineId=(string)Str::uuid(); $onHand=BigDecimal::zero(); $cost=BigDecimal::zero(); $complete=true;
                foreach($this->repository->stockMovementsForCost($workspaceId,$businessId,$line['product_id'],$data['fulfilled_date']) as $movement) {
                    $delta=BigDecimal::of((string)$movement->quantity_delta); $onHand=$onHand->plus($delta);
                    if($movement->extended_cost===null || $movement->cost_status!=='VERIFIED') { if(!$delta->isZero()) $complete=false; }
                    else $cost=$cost->plus(BigDecimal::of((string)$movement->extended_cost));
                }
                $unitCost=null; $cogs=null;
                if($complete && $onHand->isGreaterThan(BigDecimal::zero())) {
                    $unitCost=$cost->dividedBy($onHand,6,RoundingMode::HALF_UP);
                    $cogs=$unitCost->multipliedBy($line['base'])->toScale(2,RoundingMode::HALF_UP);
                }
                $this->repository->createLine([
                    'id'=>$lineId,'workspace_id'=>$workspaceId,'fulfilment_id'=>$newId,'source_transaction_line_id'=>$line['source']->id,
                    'product_id'=>$line['product_id'],'quantity_fulfilled'=>$line['quantity']->__toString(),'quantity_base'=>$line['base']->__toString(),
                    'unit_conversion_id'=>$line['conversion_id'],'unit_cost_base'=>$unitCost?->toScale(6,RoundingMode::HALF_UP)->__toString(),
                    'cogs_total'=>$cogs?->__toString(),'cost_status'=>$cogs===null?'UNAVAILABLE':'VERIFIED','created_at'=>now(),
                ]);
                $this->repository->createMovement([
                    'id'=>(string)Str::uuid(),'workspace_id'=>$workspaceId,'business_id'=>$businessId,'product_id'=>$line['product_id'],
                    'goods_receipt_line_id'=>null,'sales_fulfilment_line_id'=>$lineId,'reversal_of_movement_id'=>null,
                    'movement_type'=>'SALES_FULFILMENT','quantity_delta'=>$line['base']->negated()->__toString(),
                    'unit_cost_base'=>$unitCost?->toScale(6,RoundingMode::HALF_UP)->__toString(),
                    'extended_cost'=>$cogs===null?null:$cogs->negated()->__toString(),'cost_status'=>$cogs===null?'UNAVAILABLE':'VERIFIED',
                    'movement_date'=>$data['fulfilled_date'],'created_by_user_id'=>$userId,'created_at'=>now(),
                ]);
            }
            $audit->record('SALES_FULFILMENT_POSTED',$workspaceId,$userId,['business_id'=>$businessId,'sales_transaction_id'=>$transactionId,'sales_fulfilment_id'=>$newId,'line_count'=>count($prepared)]);
            return (object)['id'=>$newId,'status'=>'POSTED','sales_transaction_id'=>$transactionId,'fulfilled_date'=>$data['fulfilled_date'],'business_id'=>$businessId,'idempotent_replay'=>false];
        },$workspaceId,$data['idempotency_key']);

        if($record->business_id!==$businessId || $record->sales_transaction_id!==$transactionId) throw new SalesFulfilmentRuleViolation('This idempotency key has already been used for another fulfilment.',422,['idempotency_key'=>['This idempotency key has already been used for another fulfilment.']],'VALIDATION_FAILED');
        $replay=$record->id!==$newId;
        return ['data'=>['id'=>$record->id,'status'=>$record->status,'sales_transaction_id'=>$record->sales_transaction_id,'fulfilled_date'=>$record->fulfilled_date,'idempotent_replay'=>$replay],'status'=>$replay?200:201];
    }

    public function reverse(string $workspaceId,string $businessId,string $fulfilmentId,string $userId,string $reason,AuditLogger $audit): array
    {
        return $this->repository->transaction(function() use($workspaceId,$businessId,$fulfilmentId,$userId,$reason,$audit): array {
            $fulfilment=$this->repository->lockFulfilment($workspaceId,$businessId,$fulfilmentId);
            if($fulfilment===null) throw new SalesFulfilmentRuleViolation('The fulfilment was not found.',404,[],'NOT_FOUND');
            if($fulfilment->status==='REVERSED') return ['data'=>['id'=>$fulfilmentId,'status'=>'REVERSED','already_reversed'=>true],'status'=>200];
            if($fulfilment->status!=='POSTED') throw new SalesFulfilmentRuleViolation('Only a posted fulfilment can be reversed.',409);
            $lines=$this->repository->fulfilmentLines($workspaceId,$fulfilmentId);
            if($this->repository->hasPostedReturns($workspaceId,$lines->pluck('id')->all())) throw new SalesFulfilmentRuleViolation('Reverse or resolve posted sales returns before reversing this fulfilment.',409);
            $products=$lines->pluck('product_id')->unique()->sort()->values()->all();
            $this->repository->lockProducts($workspaceId,$businessId,$products);
            foreach($lines as $line) {
                $movement=$this->repository->movementForLine($workspaceId,(string)$line->id);
                if($movement===null) throw new SalesFulfilmentRuleViolation('The original stock movement is missing.',409);
                $quantity=BigDecimal::of((string)$movement->quantity_delta);
                $this->repository->createMovement([
                    'id'=>(string)Str::uuid(),'workspace_id'=>$workspaceId,'business_id'=>$businessId,'product_id'=>$line->product_id,
                    'goods_receipt_line_id'=>null,'sales_fulfilment_line_id'=>null,'reversal_of_movement_id'=>$movement->id,
                    'movement_type'=>'SALES_FULFILMENT_REVERSAL','quantity_delta'=>$quantity->negated()->toScale(4,RoundingMode::HALF_UP)->__toString(),
                    'unit_cost_base'=>$movement->unit_cost_base,
                    'extended_cost'=>$movement->extended_cost===null?null:BigDecimal::of((string)$movement->extended_cost)->negated()->toScale(2,RoundingMode::HALF_UP)->__toString(),
                    'cost_status'=>$movement->cost_status??'UNAVAILABLE','movement_date'=>now()->toDateString(),
                    'created_by_user_id'=>$userId,'created_at'=>now(),
                ]);
            }
            $this->repository->markReversed($workspaceId,$businessId,$fulfilmentId,$userId,$reason);
            $audit->record('SALES_FULFILMENT_REVERSED',$workspaceId,$userId,['business_id'=>$businessId,'sales_fulfilment_id'=>$fulfilmentId,'reason'=>$reason]);
            return ['data'=>['id'=>$fulfilmentId,'status'=>'REVERSED','already_reversed'=>false],'status'=>200];
        });
    }
}
