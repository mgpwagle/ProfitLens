<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_documents', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('business_id', 36);
            $table->char('source_file_id', 36);
            $table->string('document_type', 32)->default('UNKNOWN');
            $table->string('source_format', 16);
            $table->string('status', 24)->default('NEEDS_REVIEW');
            $table->char('content_fingerprint', 64);
            $table->string('supplier_name', 200)->nullable();
            $table->string('invoice_number', 100)->nullable();
            $table->date('invoice_date')->nullable();
            $table->char('currency', 3)->nullable();
            $table->decimal('subtotal', 20, 2)->nullable();
            $table->decimal('discount_total', 20, 2)->default(0);
            $table->decimal('tax_total', 20, 2)->nullable();
            $table->decimal('grand_total', 20, 2)->nullable();
            $table->json('line_items')->nullable();
            $table->json('extraction_payload')->nullable();
            $table->json('validation_errors')->nullable();
            $table->char('duplicate_of_id', 36)->nullable();
            $table->unsignedInteger('review_version')->default(0);
            $table->char('created_by_user_id', 36);
            $table->char('reviewed_by_user_id', 36)->nullable();
            $table->dateTime('reviewed_at', 6)->nullable();
            $table->char('rejected_by_user_id', 36)->nullable();
            $table->dateTime('rejected_at', 6)->nullable();
            $table->string('rejection_reason', 500)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6)->nullable();
            $table->unique(['workspace_id', 'id'], 'uq_business_documents_workspace_id');
            $table->unique(['workspace_id', 'business_id', 'content_fingerprint'], 'uq_business_document_fingerprint');
            $table->index(['workspace_id', 'business_id', 'status', 'created_at'], 'ix_business_documents_queue');
            $table->index(['workspace_id', 'business_id', 'invoice_number'], 'ix_business_documents_invoice');
            $table->foreign(['workspace_id', 'business_id'], 'fk_business_documents_business')
                ->references(['workspace_id', 'id'])->on('businesses');
            $table->foreign(['workspace_id', 'source_file_id'], 'fk_business_documents_file')
                ->references(['workspace_id', 'id'])->on('workspace_files');
            $table->foreign('created_by_user_id', 'fk_business_documents_creator')->references('id')->on('users');
            $table->foreign('reviewed_by_user_id', 'fk_business_documents_reviewer')->references('id')->on('users');
            $table->foreign('rejected_by_user_id', 'fk_business_documents_rejector')->references('id')->on('users');
            $table->foreign(['workspace_id', 'duplicate_of_id'], 'fk_business_documents_duplicate')
                ->references(['workspace_id', 'id'])->on('business_documents');
        });

        Schema::create('business_document_records', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('business_id', 36);
            $table->char('document_id', 36);
            $table->string('record_type', 32);
            $table->json('record_snapshot');
            $table->char('created_by_user_id', 36);
            $table->dateTime('created_at', 6);
            $table->unique(['workspace_id', 'document_id'], 'uq_business_document_record_once');
            $table->foreign(['workspace_id', 'business_id'], 'fk_document_records_business')
                ->references(['workspace_id', 'id'])->on('businesses');
            $table->foreign(['workspace_id', 'document_id'], 'fk_document_records_document')
                ->references(['workspace_id', 'id'])->on('business_documents');
            $table->foreign('created_by_user_id', 'fk_document_records_creator')->references('id')->on('users');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_document_records');
        Schema::dropIfExists('business_documents');
    }
};
