<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 6 — orquestração: comandos (pedidos ao Atlas ou execuções de workflow),
 * workflows reutilizáveis e etapas como tarefas (com checkpoints humanos,
 * tentativas e timeout).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workflows', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->text('description')->nullable();
            // Etapas versionadas atomicamente com o workflow (ver docs/WORKFLOWS.md).
            $table->jsonb('steps')->default('[]');
            $table->unsignedSmallInteger('max_parallel')->default(3);
            $table->unsignedInteger('version')->default(1);
            $table->boolean('is_system')->default(false);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('commands', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('project_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('workflow_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('workflow_version')->nullable();
            $table->foreignUuid('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 200);
            $table->text('request');
            $table->string('status', 20)->default('awaiting_plan');
            $table->unsignedSmallInteger('max_parallel')->default(3);
            $table->text('plan_summary')->nullable();
            $table->text('report')->nullable();
            $table->timestamp('planned_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'status']);
        });

        DB::statement("ALTER TABLE commands ADD CONSTRAINT commands_status_check CHECK (status IN ('awaiting_plan','running','awaiting_report','completed','failed','cancelled'))");

        Schema::create('command_updates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('command_id')->constrained()->cascadeOnDelete();
            $table->string('author_type', 10);
            $table->uuid('author_id')->nullable();
            $table->text('body');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['command_id', 'created_at']);
        });

        Schema::table('tasks', function (Blueprint $table) {
            $table->foreignUuid('command_id')->nullable()->after('project_id')->constrained()->nullOnDelete();
            $table->string('step_key', 60)->nullable()->after('command_id');
            $table->string('kind', 12)->default('work')->after('step_key');
            $table->unsignedSmallInteger('timeout_minutes')->nullable();
            $table->unsignedTinyInteger('max_attempts')->default(1);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->index('command_id');
        });

        DB::statement("ALTER TABLE tasks ADD CONSTRAINT tasks_kind_check CHECK (kind IN ('work','checkpoint'))");
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropConstrainedForeignId('command_id');
            $table->dropColumn(['step_key', 'kind', 'timeout_minutes', 'max_attempts', 'attempts']);
        });
        Schema::dropIfExists('command_updates');
        Schema::dropIfExists('commands');
        Schema::dropIfExists('workflows');
    }
};
