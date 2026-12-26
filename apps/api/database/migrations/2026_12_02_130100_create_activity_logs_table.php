<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Trilha de auditoria e feed de atividades (append-only).
 * organization_id é nulo apenas para eventos sem tenant identificável
 * (ex.: tentativa de login com e-mail inexistente).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('actor_type', 20);
            $table->uuid('actor_id')->nullable();
            $table->string('event', 100);
            $table->nullableUuidMorphs('subject');
            $table->jsonb('properties')->default('{}');
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['organization_id', 'created_at']);
            $table->index(['actor_type', 'actor_id']);
            $table->index('event');
        });

        DB::statement("ALTER TABLE activity_logs ADD CONSTRAINT activity_logs_actor_type_check CHECK (actor_type IN ('user','agent','system'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
    }
};
