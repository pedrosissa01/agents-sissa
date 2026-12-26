<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 4 — aprovações humanas (vinculadas ao hash da operação) e artefatos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approvals', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('project_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('task_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('conversation_id')->nullable()->constrained()->nullOnDelete();
            $table->string('requested_by_type', 10);
            $table->uuid('requested_by_id')->nullable();
            $table->string('action', 30);
            $table->string('title', 200);
            $table->text('justification');
            $table->jsonb('affected_resources')->default('[]');
            $table->jsonb('risks')->default('[]');
            $table->jsonb('payload')->default('{}');
            $table->char('action_hash', 64);
            $table->string('status', 20)->default('pending');
            $table->timestamp('expires_at');
            $table->foreignUuid('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->text('resolution_note')->nullable();
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'status']);
            $table->index('action_hash');
        });

        DB::statement("ALTER TABLE approvals ADD CONSTRAINT approvals_status_check CHECK (status IN ('pending','approved','rejected','changes_requested','expired','consumed'))");

        Schema::create('artifacts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('project_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('task_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('conversation_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignUuid('message_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 200);
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('size');
            $table->char('sha256', 64);
            $table->string('disk', 20);
            $table->string('path', 300);
            $table->string('created_by_type', 10);
            $table->uuid('created_by_id')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'created_at']);
            $table->index('task_id');
            $table->index('conversation_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('artifacts');
        Schema::dropIfExists('approvals');
    }
};
