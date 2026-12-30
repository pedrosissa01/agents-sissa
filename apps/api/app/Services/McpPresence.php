<?php

namespace App\Services;

use App\Enums\AgentStatus;
use App\Enums\DeliveryStatus;
use App\Events\MessageUpdated;
use App\Models\Agent;
use App\Models\MessageDelivery;
use App\Models\OrganizationMember;
use App\Models\PersonalAccessToken;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Presença real dos executores (Claude Code ou IA local): baseada no último uso dos
 * tokens MCP. Nenhum status é inventado — sem uso recente, agentes ficam offline.
 */
class McpPresence
{
    public const ACTIVE_WINDOW_MINUTES = 10;

    /** @return Builder<PersonalAccessToken> */
    public function tokens(string $organizationId): Builder
    {
        return PersonalAccessToken::query()
            ->where('organization_id', $organizationId)
            ->whereJsonContains('abilities', 'mcp')
            ->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            // Somente tokens cujo dono ainda é owner/admin da organização.
            ->whereIn('tokenable_id', OrganizationMember::query()
                ->where('organization_id', $organizationId)
                ->whereIn('role', ['owner', 'admin'])
                ->select('user_id'));
    }

    /** @return array{status: string, detail: string, last_used_at: string|null} */
    public function integrationStatus(string $organizationId): array
    {
        $tokens = $this->tokens($organizationId)->whereNull('mcp_client')->get(['id', 'mcp_seen_at']);
        $last = $tokens->max('mcp_seen_at');

        if ($tokens->isEmpty()) {
            return ['status' => 'not_configured', 'detail' => 'Nenhum token MCP criado. Conecte o Claude Code em Servidores MCP.', 'last_used_at' => null];
        }

        if ($last && $last->gt(now()->subMinutes(self::ACTIVE_WINDOW_MINUTES))) {
            return ['status' => 'connected', 'detail' => 'Sessão do Claude Code ativa (último uso '.$last->diffForHumans().').', 'last_used_at' => $last->toIso8601String()];
        }

        return [
            'status' => 'disconnected',
            'detail' => $last ? 'Sem atividade desde '.$last->diffForHumans().'.' : 'Token criado, mas ainda não utilizado.',
            'last_used_at' => $last?->toIso8601String(),
        ];
    }

    /** @return array{status: string, detail: string, last_used_at: string|null} */
    public function localAiStatus(string $organizationId): array
    {
        $token = $this->tokens($organizationId)->whereNotNull('mcp_client')->orderByDesc('mcp_seen_at')->first();

        if (! $token) {
            return ['status' => 'not_configured', 'detail' => 'Opcional. Veja como ligar em Servidores MCP.', 'last_used_at' => null];
        }

        $model = Str::after((string) $token->mcp_client, 'local-ai:');
        $active = $token->mcp_seen_at?->gt(now()->subMinutes(self::ACTIVE_WINDOW_MINUTES)) ?? false;

        return [
            'status' => $active ? 'connected' : 'disconnected',
            'detail' => $active ? "Executor ativo com o modelo {$model}." : "Executor parado (último modelo: {$model}).",
            'last_used_at' => $token->mcp_seen_at?->toIso8601String(),
        ];
    }

    /**
     * IDs dos agentes representados por tokens com uso recente.
     *
     * @return Collection<int, string>
     */
    public function activeAgentIds(string $organizationId): Collection
    {
        $active = $this->tokens($organizationId)
            ->where('mcp_seen_at', '>', now()->subMinutes(self::ACTIVE_WINDOW_MINUTES))
            ->get(['id', 'agent_ids']);

        if ($active->isEmpty()) {
            return collect();
        }

        $query = Agent::query()->where('organization_id', $organizationId);
        if (! $active->contains(fn (PersonalAccessToken $t) => $t->agent_ids === null)) {
            $query->whereIn('id', $active->flatMap(fn (PersonalAccessToken $t) => $t->agent_ids ?? [])->unique());
        }

        return $query->pluck('id');
    }

    /** Sincroniza status dos agentes de uma organização com a presença real. */
    public function sync(string $organizationId): void
    {
        $active = $this->activeAgentIds($organizationId);

        Agent::query()->where('organization_id', $organizationId)->get()->each(function (Agent $agent) use ($active) {
            $isActive = $active->contains($agent->getKey());

            if ($isActive && $agent->status === AgentStatus::Offline) {
                $agent->transitionTo(AgentStatus::Available);
            } elseif (! $isActive && $agent->status !== AgentStatus::Offline && $agent->status !== AgentStatus::Paused) {
                $agent->transitionTo(AgentStatus::Offline);
            }
        });
    }

    /** Reivindicações expiradas voltam para a fila. */
    public function releaseExpiredClaims(): int
    {
        $expired = MessageDelivery::query()
            ->where('status', DeliveryStatus::Claimed->value)
            ->where('claimed_at', '<', now()->subMinutes(MessageDelivery::CLAIM_TTL_MINUTES))
            ->with(['message', 'conversation'])
            ->get();

        foreach ($expired as $delivery) {
            $delivery->update(['status' => DeliveryStatus::Pending, 'claimed_at' => null, 'claimed_by_token_id' => null]);
            MessageUpdated::dispatch($delivery->message, $delivery->conversation->userIds()->all());
        }

        return $expired->count();
    }
}
