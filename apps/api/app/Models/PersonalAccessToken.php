<?php

namespace App\Models;

use Illuminate\Support\Carbon;
use Laravel\Sanctum\PersonalAccessToken as SanctumToken;

/**
 * Token Sanctum com organização e escopo de agentes (integração MCP).
 *
 * @property string|null $organization_id
 * @property array<int, string>|null $agent_ids null = todos os agentes da organização
 * @property Carbon|null $mcp_seen_at
 * @property string|null $mcp_client "local-ai:<modelo>" ou null (cliente MCP)
 * @property string|null $tokenable_id
 */
class PersonalAccessToken extends SanctumToken
{
    protected $casts = [
        'abilities' => 'json',
        'agent_ids' => 'array',
        'last_used_at' => 'datetime',
        'mcp_seen_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    protected $fillable = ['name', 'token', 'abilities', 'expires_at', 'organization_id', 'agent_ids'];

    public function allowsAgent(string $agentId): bool
    {
        return $this->agent_ids === null || in_array($agentId, $this->agent_ids, true);
    }
}
