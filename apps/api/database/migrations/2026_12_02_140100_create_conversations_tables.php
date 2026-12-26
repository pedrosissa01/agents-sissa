<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Conversas (diretas com um agente ou grupos), participantes polimórficos
 * (usuário/agente) e mensagens.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->string('type', 10);
            $table->string('title', 120)->nullable();
            // Chave de unicidade para conversas diretas: "<user_id>:<agent_id>".
            $table->string('direct_key', 80)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('last_message_id')->nullable();
            $table->timestamp('last_message_at')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'direct_key']);
            $table->index(['organization_id', 'last_message_at']);
        });

        DB::statement("ALTER TABLE conversations ADD CONSTRAINT conversations_type_check CHECK (type IN ('direct','group'))");

        Schema::create('conversation_participants', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('conversation_id')->constrained()->cascadeOnDelete();
            $table->string('participant_type', 10);
            $table->uuid('participant_id');
            $table->string('role', 10)->default('member');
            $table->timestamp('last_read_at')->nullable();
            $table->timestamps();

            $table->unique(['conversation_id', 'participant_type', 'participant_id']);
            $table->index(['participant_type', 'participant_id']);
        });

        DB::statement("ALTER TABLE conversation_participants ADD CONSTRAINT conversation_participants_type_check CHECK (participant_type IN ('user','agent'))");

        Schema::create('messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('conversation_id')->constrained()->cascadeOnDelete();
            $table->string('sender_type', 10);
            $table->uuid('sender_id')->nullable();
            $table->text('body');
            $table->uuid('reply_to_id')->nullable();
            $table->jsonb('metadata')->default('{}');
            $table->timestamp('edited_at')->nullable();
            $table->timestamps();

            $table->index(['conversation_id', 'created_at']);
        });

        Schema::table('messages', function (Blueprint $table) {
            $table->foreign('reply_to_id')->references('id')->on('messages')->nullOnDelete();
        });

        Schema::table('conversations', function (Blueprint $table) {
            $table->foreign('last_message_id')->references('id')->on('messages')->nullOnDelete();
        });

        DB::statement("ALTER TABLE messages ADD CONSTRAINT messages_sender_type_check CHECK (sender_type IN ('user','agent','system'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE IF EXISTS conversations DROP CONSTRAINT IF EXISTS conversations_last_message_id_foreign');
        Schema::dropIfExists('messages');
        Schema::dropIfExists('conversation_participants');
        Schema::dropIfExists('conversations');
    }
};
