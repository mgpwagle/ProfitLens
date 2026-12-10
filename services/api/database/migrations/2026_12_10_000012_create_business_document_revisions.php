<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_document_revisions', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('business_id', 36);
            $table->char('document_id', 36);
            $table->unsignedInteger('revision_number');
            $table->string('event_type', 48);
            $table->json('snapshot');
            $table->char('actor_user_id', 36)->nullable();
            $table->dateTime('created_at', 6);
            $table->unique(['workspace_id', 'document_id', 'revision_number'], 'uq_document_revision_number');
            $table->index(['workspace_id', 'business_id', 'document_id', 'created_at'], 'ix_document_revisions_history');
            $table->foreign(['workspace_id', 'business_id'], 'fk_document_revisions_business')
                ->references(['workspace_id', 'id'])->on('businesses');
            $table->foreign(['workspace_id', 'document_id'], 'fk_document_revisions_document')
                ->references(['workspace_id', 'id'])->on('business_documents');
            $table->foreign('actor_user_id', 'fk_document_revisions_actor')
                ->references('id')->on('users');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_document_revisions');
    }
};
