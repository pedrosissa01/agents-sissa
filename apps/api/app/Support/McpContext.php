<?php

namespace App\Support;

use App\Models\Agent;
use App\Models\PersonalAccessToken;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Contexto de uma requisição MCP: token autenticado, organização e agentes
 * que o token pode representar. A identidade NUNCA vem de argumentos da ferramenta:
 * qualquer agente informado é validado contra este escopo.
 */
final readonly class McpContext
{
    public function __construct(
        public PersonalAccessToken $token,
        public string $organizationId,
        /** Dono do token: só conversas das quais ele participa são atendidas. */
        public string $userId,
    ) {}

    /** @return Builder<Agent> */
    public function agents(): Builder
    {
        return Agent::query()
            ->where('organization_id', $this->organizationId)
            ->when($this->token->agent_ids !== null, fn (Builder $q) => $q->whereIn('id', $this->token->agent_ids ?? []));
    }

    public function agent(string $slugOrId): Agent
    {
        return $this->agents()
            ->where(Str::isUuid($slugOrId) ? 'id' : 'slug', $slugOrId)
            ->firstOr(fn () => abort(403, "Este token não pode atuar como o agente \"{$slugOrId}\"."));
    }

    public function allowsAgent(string $agentId): bool
    {
        return $this->token->allowsAgent($agentId);
    }
}
