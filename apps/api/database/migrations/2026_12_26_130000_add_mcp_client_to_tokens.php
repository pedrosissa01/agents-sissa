<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Executor que usou o token por último: null = cliente MCP (Claude Code),
 * "local-ai:<modelo>" = executor de IA local. Informativo; não concede acesso.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('personal_access_tokens', function (Blueprint $table) {
            $table->string('mcp_client', 120)->nullable()->after('mcp_seen_at');
        });
    }

    public function down(): void
    {
        Schema::table('personal_access_tokens', fn (Blueprint $table) => $table->dropColumn('mcp_client'));
    }
};
