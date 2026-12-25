<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->char('merged_into_customer_id', 36)->nullable()->after('status');
            $table->foreign(['workspace_id', 'business_id', 'merged_into_customer_id'], 'fk_f3_customer_merged_into')
                ->references(['workspace_id', 'business_id', 'id'])->on('customers');
        });

        Schema::create('f3_customer_identity_reviews', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('business_id', 36);
            $table->char('customer_a_id', 36);
            $table->char('customer_b_id', 36);
            $table->string('status', 20)->default('PENDING');
            $table->text('review_note')->nullable();
            $table->char('merged_into_customer_id', 36)->nullable();
            $table->string('merge_reason', 500)->nullable();
            $table->char('created_by_user_id', 36);
            $table->char('reviewed_by_user_id', 36)->nullable();
            $table->dateTime('merged_at', 6)->nullable();
            $table->dateTime('reversed_at', 6)->nullable();
            $table->string('reversal_reason', 500)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6)->nullable();
            $table->unique(['workspace_id', 'business_id', 'id'], 'uq_f3_identity_review_scope_id');
            $table->index(['workspace_id', 'business_id', 'status', 'created_at'], 'ix_f3_identity_review_status');
            $table->foreign(['workspace_id', 'business_id'], 'fk_f3_identity_review_business')
                ->references(['workspace_id', 'id'])->on('businesses');
            $table->foreign(['workspace_id', 'business_id', 'customer_a_id'], 'fk_f3_identity_customer_a')
                ->references(['workspace_id', 'business_id', 'id'])->on('customers');
            $table->foreign(['workspace_id', 'business_id', 'customer_b_id'], 'fk_f3_identity_customer_b')
                ->references(['workspace_id', 'business_id', 'id'])->on('customers');
            $table->foreign(['workspace_id', 'business_id', 'merged_into_customer_id'], 'fk_f3_identity_merged_customer')
                ->references(['workspace_id', 'business_id', 'id'])->on('customers');
            $table->foreign('created_by_user_id', 'fk_f3_identity_review_creator')->references('id')->on('users');
            $table->foreign('reviewed_by_user_id', 'fk_f3_identity_review_reviewer')->references('id')->on('users');
        });

        Schema::create('f3_customer_identity_merge_items', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('business_id', 36);
            $table->char('review_id', 36);
            $table->string('entity_type', 32);
            $table->char('entity_id', 36);
            $table->dateTime('created_at', 6);
            $table->unique(['workspace_id', 'business_id', 'review_id', 'entity_type', 'entity_id'], 'uq_f3_merge_item');
            $table->foreign(['workspace_id', 'business_id', 'review_id'], 'fk_f3_merge_item_review')
                ->references(['workspace_id', 'business_id', 'id'])->on('f3_customer_identity_reviews');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('f3_customer_identity_merge_items');
        Schema::dropIfExists('f3_customer_identity_reviews');
        Schema::table('customers', function (Blueprint $table): void {
            $table->dropForeign('fk_f3_customer_merged_into');
            $table->dropColumn('merged_into_customer_id');
        });
    }
};
