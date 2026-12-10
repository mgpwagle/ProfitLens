<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_transactions', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('business_id', 36);
            $table->char('source_document_id', 36);
            $table->string('transaction_type', 24);
            $table->string('counterparty_name', 200);
            $table->string('invoice_number', 100);
            $table->date('transaction_date');
            $table->char('currency', 3);
            $table->decimal('subtotal', 20, 2);
            $table->decimal('discount_total', 20, 2)->default(0);
            $table->decimal('tax_total', 20, 2);
            $table->decimal('grand_total', 20, 2);
            $table->string('status', 20)->default('RECORDED');
            $table->char('created_by_user_id', 36);
            $table->dateTime('created_at', 6);
            $table->unique(['workspace_id', 'id'], 'uq_business_transactions_workspace_id');
            $table->unique(['workspace_id', 'source_document_id'], 'uq_business_transaction_source');
            $table->index(['workspace_id', 'business_id', 'transaction_type', 'transaction_date'], 'ix_business_transactions_period');
            $table->foreign(['workspace_id', 'business_id'], 'fk_business_transactions_business')
                ->references(['workspace_id', 'id'])->on('businesses');
            $table->foreign(['workspace_id', 'source_document_id'], 'fk_business_transactions_document')
                ->references(['workspace_id', 'id'])->on('business_documents');
            $table->foreign('created_by_user_id', 'fk_business_transactions_creator')->references('id')->on('users');
        });

        Schema::create('business_transaction_lines', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('transaction_id', 36);
            $table->unsignedSmallInteger('line_number');
            $table->string('description', 200);
            $table->decimal('quantity', 20, 4);
            $table->string('unit', 32)->nullable();
            $table->decimal('rate', 20, 4);
            $table->decimal('tax_amount', 20, 2)->default(0);
            $table->decimal('line_total', 20, 2);
            $table->dateTime('created_at', 6);
            $table->unique(['workspace_id', 'transaction_id', 'line_number'], 'uq_business_transaction_line_number');
            $table->foreign(['workspace_id', 'transaction_id'], 'fk_business_transaction_lines_transaction')
                ->references(['workspace_id', 'id'])->on('business_transactions');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_transaction_lines');
        Schema::dropIfExists('business_transactions');
    }
};
