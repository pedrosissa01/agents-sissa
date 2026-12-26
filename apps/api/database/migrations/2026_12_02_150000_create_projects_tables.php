<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Projetos (com instruções estilo CLAUDE.md) e vínculo projeto × agente.
 * Repositórios ficam em jsonb (lista pequena, sem consultas relacionais) — ver docs/DATABASE.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->string('slug', 60);
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->string('status', 20)->default('active');
            $table->string('color', 20)->nullable();
            $table->jsonb('stack')->default('[]');
            $table->jsonb('repositories')->default('[]');
            $table->text('instructions')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['organization_id', 'slug']);
        });

        DB::statement("ALTER TABLE projects ADD CONSTRAINT projects_status_check CHECK (status IN ('active','paused','archived'))");

        Schema::create('project_agents', function (Blueprint $table) {
            $table->foreignUuid('project_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('agent_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->primary(['project_id', 'agent_id']);
            $table->index('agent_id');
        });

        Schema::table('conversations', function (Blueprint $table) {
            $table->foreignUuid('project_id')->nullable()->after('organization_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('conversations', fn (Blueprint $table) => $table->dropConstrainedForeignId('project_id'));
        Schema::dropIfExists('project_agents');
        Schema::dropIfExists('projects');
    }
};
