<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 5 — memória persistente unificada e base de conhecimento versionada.
 * Busca textual: tsvector (português) + GIN. Busca semântica: coluna vector
 * opcional (pgvector), preenchida somente com um provedor de embeddings configurado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('memories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->string('scope', 15);
            $table->foreignUuid('agent_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignUuid('project_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignUuid('task_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignUuid('conversation_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('category', 20)->default('note');
            $table->jsonb('tags')->default('[]');
            $table->text('content');
            $table->unsignedTinyInteger('importance')->default(3);
            $table->string('created_by_type', 10);
            $table->uuid('created_by_id')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'scope']);
            $table->index('agent_id');
            $table->index('project_id');
        });

        DB::statement("ALTER TABLE memories ADD CONSTRAINT memories_scope_check CHECK (scope IN ('agent','project','organization','execution','conversation'))");
        DB::statement("ALTER TABLE memories ADD CONSTRAINT memories_category_check CHECK (category IN ('preference','decision','requirement','architecture','fact','note','lesson'))");
        DB::statement('ALTER TABLE memories ADD CONSTRAINT memories_importance_check CHECK (importance BETWEEN 1 AND 5)');
        // Coerência escopo × vínculo.
        DB::statement("ALTER TABLE memories ADD CONSTRAINT memories_scope_links_check CHECK (
            (scope <> 'agent' OR agent_id IS NOT NULL) AND
            (scope <> 'project' OR project_id IS NOT NULL) AND
            (scope <> 'execution' OR task_id IS NOT NULL) AND
            (scope <> 'conversation' OR conversation_id IS NOT NULL))");
        DB::statement("ALTER TABLE memories ADD COLUMN search tsvector GENERATED ALWAYS AS (to_tsvector('portuguese', coalesce(content, '') || ' ' || coalesce(tags::text, ''))) STORED");
        DB::statement('CREATE INDEX memories_search_idx ON memories USING GIN (search)');
        DB::statement('ALTER TABLE memories ADD COLUMN embedding vector(1536)');

        Schema::create('knowledge_documents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('project_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('folder', 200)->default('');
            $table->string('title', 200);
            $table->string('kind', 20)->default('markdown');
            $table->text('content');
            $table->jsonb('tags')->default('[]');
            $table->foreignUuid('artifact_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->string('created_by_type', 10);
            $table->uuid('created_by_id')->nullable();
            $table->string('updated_by_type', 10)->nullable();
            $table->uuid('updated_by_id')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['organization_id', 'project_id', 'folder']);
        });

        DB::statement("ALTER TABLE knowledge_documents ADD CONSTRAINT knowledge_documents_kind_check CHECK (kind IN ('markdown','text','pdf'))");
        DB::statement("ALTER TABLE knowledge_documents ADD COLUMN search tsvector GENERATED ALWAYS AS (setweight(to_tsvector('portuguese', coalesce(title, '')), 'A') || setweight(to_tsvector('portuguese', coalesce(content, '')), 'B')) STORED");
        DB::statement('CREATE INDEX knowledge_documents_search_idx ON knowledge_documents USING GIN (search)');
        DB::statement('ALTER TABLE knowledge_documents ADD COLUMN embedding vector(1536)');

        Schema::create('knowledge_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('document_id')->constrained('knowledge_documents')->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('title', 200);
            $table->text('content');
            $table->string('summary', 300)->nullable();
            $table->string('created_by_type', 10);
            $table->uuid('created_by_id')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['document_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('knowledge_versions');
        Schema::dropIfExists('knowledge_documents');
        Schema::dropIfExists('memories');
    }
};
