<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Agentes e versões imutáveis de prompt/configuração.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->string('slug', 60);
            $table->string('name', 80);
            $table->string('role_title', 120);
            $table->string('avatar_path')->nullable();
            $table->text('description');
            $table->text('personality')->nullable();
            $table->jsonb('specialties')->default('[]');
            $table->string('preferred_model', 80)->nullable();
            $table->string('provider', 40)->default('claude_code');
            $table->unsignedSmallInteger('autonomy_level')->default(1);
            $table->unsignedSmallInteger('max_concurrency')->default(1);
            $table->string('status', 30)->default('offline');
            $table->uuid('current_version_id')->nullable();
            $table->boolean('is_system')->default(false);
            $table->timestamp('last_activity_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['organization_id', 'slug']);
        });

        DB::statement("ALTER TABLE agents ADD CONSTRAINT agents_status_check CHECK (status IN ('available','working','planning','waiting_agent','waiting_approval','paused','offline','error','rate_limited'))");
        DB::statement('ALTER TABLE agents ADD CONSTRAINT agents_autonomy_check CHECK (autonomy_level BETWEEN 0 AND 3)');

        Schema::create('agent_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('agent_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->text('system_prompt');
            $table->text('instructions')->nullable();
            $table->jsonb('settings')->default('{}');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['agent_id', 'version']);
        });

        Schema::table('agents', function (Blueprint $table) {
            $table->foreign('current_version_id')->references('id')->on('agent_versions')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('agents', fn (Blueprint $table) => $table->dropForeign(['current_version_id']));
        Schema::dropIfExists('agent_versions');
        Schema::dropIfExists('agents');
    }
};
