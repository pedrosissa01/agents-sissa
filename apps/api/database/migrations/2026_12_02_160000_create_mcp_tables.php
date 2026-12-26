<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 3 — integração MCP.
 * - personal_access_tokens ganha organização e escopo de agentes (null = todos).
 * - message_deliveries: fila de mensagens que cada agente precisa atender.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('personal_access_tokens', function (Blueprint $table) {
            $table->foreignUuid('organization_id')->nullable()->after('tokenable_id')->constrained()->cascadeOnDelete();
            $table->jsonb('agent_ids')->nullable()->after('abilities');
        });

        Schema::create('message_deliveries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('message_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('agent_id')->constrained()->cascadeOnDelete();
            $table->string('status', 12)->default('pending');
            $table->unsignedSmallInteger('depth')->default(0);
            $table->timestamp('claimed_at')->nullable();
            $table->unsignedBigInteger('claimed_by_token_id')->nullable();
            $table->foreignUuid('reply_message_id')->nullable()->constrained('messages')->nullOnDelete();
            $table->string('note', 500)->nullable();
            $table->timestamps();

            $table->unique(['message_id', 'agent_id']);
            $table->index(['agent_id', 'status']);
            $table->index(['status', 'claimed_at']);
        });

        DB::statement("ALTER TABLE message_deliveries ADD CONSTRAINT message_deliveries_status_check CHECK (status IN ('pending','claimed','replied','dismissed'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('message_deliveries');
        Schema::table('personal_access_tokens', function (Blueprint $table) {
            $table->dropConstrainedForeignId('organization_id');
            $table->dropColumn('agent_ids');
        });
    }
};
