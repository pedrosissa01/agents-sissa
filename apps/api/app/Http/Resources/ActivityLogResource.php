<?php

namespace App\Http\Resources;

use App\Enums\ActorType;
use App\Models\ActivityLog;
use App\Models\Agent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ActivityLog */
class ActivityLogResource extends JsonResource
{
    /** Descrições legíveis por evento. Eventos desconhecidos exibem o identificador. */
    private const DESCRIPTIONS = [
        'auth.login' => 'entrou na plataforma',
        'auth.logout' => 'saiu da plataforma',
        'auth.login_failed' => 'tentativa de login sem sucesso',
        'kill_switch.activated' => 'ativou o kill switch global',
        'kill_switch.deactivated' => 'desativou o kill switch global',
        'organization.created' => 'criou a organização',
        'conversation.direct_created' => 'iniciou uma conversa',
        'conversation.group_created' => 'criou um grupo',
        'agent.created' => 'criou um agente',
        'agent.updated' => 'atualizou um agente',
        'agent.deleted' => 'excluiu um agente',
        'agent.version_published' => 'publicou nova versão de prompt',
        'agent.version_restored' => 'restaurou uma versão de prompt',
        'project.created' => 'criou um projeto',
        'project.updated' => 'atualizou um projeto',
        'project.archived' => 'arquivou um projeto',
        'mcp_token.created' => 'criou um token de acesso MCP',
        'mcp_token.revoked' => 'revogou um token de acesso MCP',
        'agent.replied' => 'respondeu uma mensagem',
        'agent.note' => 'registrou uma atividade',
        'task.created' => 'criou uma tarefa',
        'task.status_changed' => 'alterou o status de uma tarefa',
        'approval.requested' => 'solicitou uma aprovação',
        'approval.approved' => 'aprovou uma solicitação',
        'approval.rejected' => 'rejeitou uma solicitação',
        'approval.changes_requested' => 'pediu alterações em uma solicitação',
        'artifact.uploaded' => 'enviou um artefato',
        'approval.consumed' => 'executou uma operação aprovada',
        'memory.created' => 'registrou uma memória',
        'memory.updated' => 'corrigiu uma memória',
        'memory.deleted' => 'excluiu uma memória',
        'knowledge.created' => 'criou um documento',
        'knowledge.updated' => 'atualizou um documento',
        'command.created' => 'enviou um pedido à Central de comando',
        'command.planned' => 'planejou um comando',
        'command.completed' => 'consolidou um comando',
    ];

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $actorName = match ($this->actor_type) {
            ActorType::User => $this->actorUser?->name,
            ActorType::System => 'Sistema',
            ActorType::Agent => Agent::withTrashed()->find($this->actor_id)?->name,
        };

        return [
            'id' => $this->id,
            'event' => $this->event,
            'description' => self::DESCRIPTIONS[$this->event] ?? $this->event,
            'actor' => [
                'type' => $this->actor_type->value,
                'id' => $this->actor_id,
                'name' => $actorName,
            ],
            'subject' => $this->subject_type ? ['type' => $this->subject_type, 'id' => $this->subject_id] : null,
            'properties' => (object) ($this->properties ?? []),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
