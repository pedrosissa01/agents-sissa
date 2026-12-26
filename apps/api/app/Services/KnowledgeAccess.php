<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\KnowledgeDocument;
use App\Models\Memory;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Regras de visibilidade de memórias e documentos — único lugar onde elas vivem.
 */
class KnowledgeAccess
{
    /**
     * Memórias que um agente pode ler (via MCP), considerando o dono do token
     * para memórias de conversa.
     *
     * @return Builder<Memory>
     */
    public function memoriesForAgent(Agent $agent, string $ownerUserId): Builder
    {
        $projectIds = $agent->projects()->pluck('projects.id');

        return Memory::query()->where('organization_id', $agent->organization_id)->where(fn (Builder $q) => $q
            ->where('scope', 'organization')
            ->orWhere(fn (Builder $w) => $w->where('scope', 'agent')->where('agent_id', $agent->getKey()))
            ->orWhere(fn (Builder $w) => $w->where('scope', 'project')->whereIn('project_id', $projectIds))
            ->orWhere(fn (Builder $w) => $w->where('scope', 'execution')->whereHas('task', fn (Builder $t) => $t->whereIn('project_id', $projectIds)))
            ->orWhere(fn (Builder $w) => $w->where('scope', 'conversation')->whereIn('conversation_id', fn ($sub) => $sub
                ->select('a.conversation_id')->from('conversation_participants as a')
                ->join('conversation_participants as u', 'u.conversation_id', '=', 'a.conversation_id')
                ->where('a.participant_type', 'agent')->where('a.participant_id', $agent->getKey())
                ->where('u.participant_type', 'user')->where('u.participant_id', $ownerUserId))));
    }

    /**
     * Memórias visíveis a um usuário na interface. Memórias de conversa só para participantes.
     *
     * @return Builder<Memory>
     */
    public function memoriesForUser(User $user, string $organizationId): Builder
    {
        return Memory::query()->where('organization_id', $organizationId)->where(fn (Builder $q) => $q
            ->where('scope', '!=', 'conversation')
            ->orWhereIn('conversation_id', fn ($sub) => $sub->select('conversation_id')->from('conversation_participants')
                ->where('participant_type', 'user')->where('participant_id', $user->getKey())));
    }

    /**
     * Documentos que um agente pode ler: da organização (sem projeto) ou dos projetos dele.
     *
     * @return Builder<KnowledgeDocument>
     */
    public function documentsForAgent(Agent $agent): Builder
    {
        $projectIds = $agent->projects()->pluck('projects.id');

        return KnowledgeDocument::query()->where('organization_id', $agent->organization_id)
            ->where(fn (Builder $q) => $q->whereNull('project_id')->orWhereIn('project_id', $projectIds));
    }
}
