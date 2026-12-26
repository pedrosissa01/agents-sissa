<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 4 — tarefas (estilo Linear): identificador por projeto (CSH-12), status,
 * prioridade, critérios de aceite, subtarefas, dependências, colaboradores,
 * comentários e histórico de alterações.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->string('key', 6)->nullable()->after('slug');
            $table->unsignedInteger('task_counter')->default(0)->after('key');
        });

        // Chaves para projetos existentes: 3 primeiras letras (ex.: CAS), únicas por organização.
        foreach (DB::table('projects')->orderBy('created_at')->get() as $project) {
            $base = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $project->name) ?: 'PRJ', 0, 3));
            $key = $base;
            for ($i = 2; DB::table('projects')->where('organization_id', $project->organization_id)->where('key', $key)->exists(); $i++) {
                $key = substr($base, 0, 2).$i;
            }
            DB::table('projects')->where('id', $project->id)->update(['key' => $key]);
        }

        Schema::table('projects', function (Blueprint $table) {
            $table->unique(['organization_id', 'key']);
        });

        Schema::create('tasks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('project_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->uuid('parent_id')->nullable();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->string('status', 20)->default('backlog');
            $table->string('priority', 10)->default('medium');
            $table->foreignUuid('assignee_agent_id')->nullable()->constrained('agents')->nullOnDelete();
            $table->jsonb('acceptance_criteria')->default('[]');
            $table->unsignedTinyInteger('progress')->default(0);
            $table->text('result')->nullable();
            $table->timestamp('due_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->string('created_by_type', 10);
            $table->uuid('created_by_id')->nullable();
            $table->foreignUuid('source_message_id')->nullable()->constrained('messages')->nullOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();

            $table->unique(['project_id', 'number']);
            $table->index(['organization_id', 'status']);
            $table->index('assignee_agent_id');
            $table->index('parent_id');
        });

        // FK autorreferente só após a PK existir.
        Schema::table('tasks', fn (Blueprint $table) => $table->foreign('parent_id')->references('id')->on('tasks')->nullOnDelete());

        DB::statement("ALTER TABLE tasks ADD CONSTRAINT tasks_status_check CHECK (status IN ('backlog','pending','planning','running','blocked','awaiting_approval','in_review','done','failed','cancelled'))");
        DB::statement("ALTER TABLE tasks ADD CONSTRAINT tasks_priority_check CHECK (priority IN ('low','medium','high','urgent'))");
        DB::statement('ALTER TABLE tasks ADD CONSTRAINT tasks_progress_check CHECK (progress <= 100)');

        Schema::create('task_collaborators', function (Blueprint $table) {
            $table->foreignUuid('task_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('agent_id')->constrained()->cascadeOnDelete();
            $table->primary(['task_id', 'agent_id']);
        });

        Schema::create('task_dependencies', function (Blueprint $table) {
            $table->foreignUuid('task_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('depends_on_id')->constrained('tasks')->cascadeOnDelete();
            $table->primary(['task_id', 'depends_on_id']);
            $table->index('depends_on_id');
        });

        DB::statement('ALTER TABLE task_dependencies ADD CONSTRAINT task_dependencies_no_self CHECK (task_id <> depends_on_id)');

        Schema::create('task_comments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('task_id')->constrained()->cascadeOnDelete();
            $table->string('author_type', 10);
            $table->uuid('author_id')->nullable();
            $table->text('body');
            $table->string('kind', 12)->default('comment');
            $table->timestamps();

            $table->index(['task_id', 'created_at']);
        });

        DB::statement("ALTER TABLE task_comments ADD CONSTRAINT task_comments_kind_check CHECK (kind IN ('comment','progress','result','system'))");

        // Histórico de alterações (append-only).
        Schema::create('task_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('task_id')->constrained()->cascadeOnDelete();
            $table->string('actor_type', 10);
            $table->uuid('actor_id')->nullable();
            $table->string('field', 40);
            $table->jsonb('from')->nullable();
            $table->jsonb('to')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['task_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('task_events');
        Schema::dropIfExists('task_comments');
        Schema::dropIfExists('task_dependencies');
        Schema::dropIfExists('task_collaborators');
        Schema::dropIfExists('tasks');
        Schema::table('projects', function (Blueprint $table) {
            $table->dropUnique(['organization_id', 'key']);
            $table->dropColumn(['key', 'task_counter']);
        });
    }
};
