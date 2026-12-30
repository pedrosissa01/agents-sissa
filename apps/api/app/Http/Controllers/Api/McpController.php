<?php

namespace App\Http\Controllers\Api;

use App\Enums\ActorType;
use App\Enums\AgentStatus;
use App\Enums\DeliveryStatus;
use App\Enums\ParticipantType;
use App\Http\Controllers\Controller;
use App\Http\Resources\MessageResource;
use App\Models\Agent;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageDelivery;
use App\Models\Project;
use App\Services\ActivityLogger;
use App\Services\ConversationService;
use App\Support\McpContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * API consumida pelo servidor MCP (apps/mcp-server). Toda autorização deriva do
 * token (McpContext); argumentos como "agent" são apenas seletores validados.
 */
class McpController extends Controller
{
    private const HISTORY = 12;

    public function __construct(
        private readonly ConversationService $conversations,
        private readonly ActivityLogger $activity,
    ) {}

    /** Resolvido sob demanda: o controller é instanciado antes do middleware ResolveMcpContext. */
    private function mcp(): McpContext
    {
        return app(McpContext::class);
    }

    public function whoami(Request $request): JsonResponse
    {
        return response()->json(['data' => [
            'user' => $request->user()->name,
            'organization_id' => $this->mcp()->organizationId,
            'token' => $this->mcp()->token->name,
            'agents' => $this->mcp()->agents()->orderBy('created_at')->get(['id', 'slug', 'name', 'role_title', 'status']),
        ]]);
    }

    public function agents(): JsonResponse
    {
        return response()->json(['data' => $this->mcp()->agents()->orderBy('created_at')->get()
            ->map(fn (Agent $a) => [
                'slug' => $a->slug, 'name' => $a->name, 'role_title' => $a->role_title,
                'status' => $a->status->value, 'specialties' => $a->specialties,
            ])]);
    }

    /** Perfil, prompt vigente e projetos (com instruções) do agente. */
    public function agentContext(string $agent): JsonResponse
    {
        $model = $this->mcp()->agent($agent)->load(['currentVersion', 'projects']);

        return response()->json(['data' => [
            'slug' => $model->slug,
            'name' => $model->name,
            'role_title' => $model->role_title,
            'description' => $model->description,
            'personality' => $model->personality,
            'specialties' => $model->specialties,
            'autonomy_level' => $model->autonomy_level,
            'prompt_version' => $model->currentVersion?->version,
            'system_prompt' => $model->currentVersion?->system_prompt,
            'instructions' => $model->currentVersion?->instructions,
            'projects' => $model->projects->map(fn (Project $p) => ['slug' => $p->slug, 'name' => $p->name, 'status' => $p->status->value])->values(),
        ]]);
    }

    /** Mensagens aguardando resposta dos agentes do escopo do token. */
    public function inbox(Request $request): JsonResponse
    {
        $data = $request->validate([
            'agent' => ['nullable', 'string', 'max:80'],
            'limit' => ['nullable', 'integer', 'between:1,20'],
        ]);

        $query = MessageDelivery::query()
            ->whereIn('agent_id', $this->mcp()->agents()->where('status', '!=', AgentStatus::Paused->value)->select('id'))
            ->whereHas('conversation', fn (Builder $q) => $this->ownedConversation($q))
            ->where(fn (Builder $q) => $q->where('status', DeliveryStatus::Pending->value)
                ->orWhere(fn (Builder $q) => $q->where('status', DeliveryStatus::Claimed->value)
                    ->where('claimed_at', '<', now()->subMinutes(MessageDelivery::CLAIM_TTL_MINUTES))))
            ->with(['agent', 'conversation.participants.agent', 'conversation.participants.user:id,name', 'message.senderUser:id,name', 'message.senderAgent'])
            ->orderBy('created_at');

        if (! empty($data['agent'])) {
            $query->where('agent_id', $this->mcp()->agent($data['agent'])->getKey());
        }

        $deliveries = $query->limit($data['limit'] ?? 10)->get();

        return response()->json(['data' => $deliveries->map(fn (MessageDelivery $d) => $this->presentDelivery($d, false))]);
    }

    /**
     * Long-poll: espera até haver mensagens pendentes (ou o tempo acabar). Permite
     * rodadas de /loop baratas no Claude Code — a fila vazia não gasta respostas do modelo.
     */
    public function waitInbox(Request $request): JsonResponse
    {
        $data = $request->validate([
            'agent' => ['nullable', 'string', 'max:80'],
            'timeout' => ['nullable', 'integer', 'between:1,45'],
        ]);
        $deadline = microtime(true) + (int) ($data['timeout'] ?? 40);

        do {
            $response = $this->inbox($request);
            if (count($response->getData(true)['data'] ?? []) > 0) {
                return $response;
            }
            usleep(1_500_000);
        } while (microtime(true) < $deadline && ! connection_aborted());

        return response()->json(['data' => [], 'meta' => ['timed_out' => true]]);
    }

    public function showDelivery(string $delivery): JsonResponse
    {
        return response()->json(['data' => $this->presentDelivery($this->delivery($delivery), true)]);
    }

    public function claim(Request $request, string $delivery): JsonResponse
    {
        $this->conversations->claim($this->delivery($delivery), (int) $this->mcp()->token->getKey());

        return response()->json(['data' => $this->presentDelivery($this->delivery($delivery), true)]);
    }

    public function reply(Request $request, string $delivery): JsonResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:20000']]);
        $model = $this->delivery($delivery);

        $reply = $this->conversations->replyAsAgent($model, trim($data['body']), (int) $this->mcp()->token->getKey());
        $this->activity->log('agent.replied', $this->mcp()->organizationId, ActorType::Agent, $model->agent_id, $reply->conversation, [
            'via' => $this->mcp()->token->mcp_client ?? 'mcp', 'token' => $this->mcp()->token->name,
        ]);

        return response()->json(['data' => (new MessageResource($reply->load(['senderAgent', 'deliveries.agent'])))->resolve()], 201);
    }

    public function dismiss(Request $request, string $delivery): JsonResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        $model = $this->delivery($delivery);
        $this->conversations->dismiss($model, $data['reason'] ?? null, (int) $this->mcp()->token->getKey());

        return response()->json(['data' => ['id' => $model->id, 'status' => 'dismissed']]);
    }

    public function history(Request $request, string $conversation): JsonResponse
    {
        $data = $request->validate(['limit' => ['nullable', 'integer', 'between:1,100']]);
        $model = $this->conversation($conversation);

        $messages = $model->messages()->with(['senderUser:id,name', 'senderAgent'])
            ->orderByDesc('created_at')->orderByDesc('id')
            ->limit($data['limit'] ?? 30)->get()->reverse()->values();

        return response()->json(['data' => [
            'conversation' => $this->presentConversation($model),
            'messages' => $messages->map(fn (Message $m) => $this->presentMessage($m)),
        ]]);
    }

    public function sendMessage(Request $request, string $conversation): JsonResponse
    {
        $data = $request->validate([
            'agent' => ['required', 'string', 'max:80'],
            'body' => ['required', 'string', 'max:20000'],
        ]);
        $model = $this->conversation($conversation);
        $agent = $this->mcp()->agent($data['agent']);
        abort_unless($model->agentIds()->contains($agent->getKey()), 403, "{$agent->name} não participa desta conversa.");

        $message = $this->conversations->postAgentMessage($model, $agent, trim($data['body']));

        return response()->json(['data' => $this->presentMessage($message->load('senderAgent'))], 201);
    }

    public function projects(): JsonResponse
    {
        return response()->json(['data' => $this->scopedProjects()->orderBy('name')->get()
            ->map(fn (Project $p) => ['slug' => $p->slug, 'name' => $p->name, 'status' => $p->status->value, 'description' => $p->description])]);
    }

    /**
     * Contexto do projeto para um agente específico: o agente precisa estar
     * vinculado ao projeto (isolamento entre projetos).
     */
    public function projectContext(Request $request, string $project): JsonResponse
    {
        $data = $request->validate(['agent' => ['required', 'string', 'max:80']]);
        $agent = $this->mcp()->agent($data['agent']);

        $model = Project::query()->forOrganization($this->mcp()->organizationId)->where('slug', $project)->firstOrFail();
        abort_unless($model->agents()->whereKey($agent->getKey())->exists(), 403, "{$agent->name} não está vinculado ao projeto {$model->name}.");

        return response()->json(['data' => [
            'slug' => $model->slug,
            'name' => $model->name,
            'status' => $model->status->value,
            'description' => $model->description,
            'stack' => $model->stack,
            'repositories' => $model->repositories,
            'instructions' => $model->instructions,
            'agents' => $model->agents()->get(['agents.slug', 'agents.name', 'agents.role_title']),
        ]]);
    }

    public function updateStatus(Request $request, string $agent): JsonResponse
    {
        // "paused" é um controle humano: o MCP não pausa nem retoma agentes.
        $data = $request->validate(['status' => ['required', Rule::in(['available', 'working', 'planning', 'waiting_agent'])]]);
        $model = $this->mcp()->agent($agent);
        abort_if($model->status === AgentStatus::Paused, 409, "{$model->name} está pausado por um humano.");
        $model->transitionTo(AgentStatus::from($data['status']));

        return response()->json(['data' => ['slug' => $model->slug, 'status' => $model->status->value]]);
    }

    public function registerActivity(Request $request): JsonResponse
    {
        $data = $request->validate([
            'agent' => ['required', 'string', 'max:80'],
            'description' => ['required', 'string', 'max:500'],
        ]);
        $agent = $this->mcp()->agent($data['agent']);
        $log = $this->activity->log('agent.note', $this->mcp()->organizationId, ActorType::Agent, $agent->getKey(), $agent, [
            'note' => $data['description'], 'via' => 'mcp',
        ]);

        return response()->json(['data' => ['id' => $log->id]], 201);
    }

    // ---------------------------------------------------------------

    /**
     * Conversas da organização das quais o DONO do token participa. A sessão do
     * Claude Code de um usuário atende apenas as conversas dele (privacidade e
     * uso individual da assinatura).
     *
     * @param  Builder<Conversation>  $query
     * @return Builder<Conversation>
     */
    private function ownedConversation(Builder $query): Builder
    {
        return $query->where('organization_id', $this->mcp()->organizationId)
            ->whereHas('participants', fn (Builder $p) => $p
                ->where('participant_type', ParticipantType::User->value)
                ->where('participant_id', $this->mcp()->userId));
    }

    /** @return Builder<Project> */
    private function scopedProjects(): Builder
    {
        return Project::query()->forOrganization($this->mcp()->organizationId)
            ->whereHas('agents', fn (Builder $q) => $q->whereIn('agents.id', $this->mcp()->agents()->select('id')));
    }

    private function delivery(string $id): MessageDelivery
    {
        return MessageDelivery::query()
            ->whereKey($id)
            ->whereIn('agent_id', $this->mcp()->agents()->select('id'))
            ->whereHas('conversation', fn (Builder $q) => $this->ownedConversation($q))
            ->with(['agent', 'conversation.participants.agent', 'conversation.participants.user:id,name', 'message.senderUser:id,name', 'message.senderAgent'])
            ->firstOr(fn () => abort(404, 'Entrega não encontrada.'));
    }

    /** Conversa da organização com ao menos um agente do escopo do token como participante. */
    private function conversation(string $id): Conversation
    {
        return Conversation::query()
            ->where(fn (Builder $q) => $this->ownedConversation($q))
            ->whereKey($id)
            ->whereHas('participants', fn (Builder $q) => $q
                ->where('participant_type', ParticipantType::Agent->value)
                ->whereIn('participant_id', $this->mcp()->agents()->select('id')))
            ->with(['participants.agent', 'participants.user:id,name'])
            ->firstOr(fn () => abort(404, 'Conversa não encontrada.'));
    }

    /** @return array<string, mixed> */
    private function presentDelivery(MessageDelivery $d, bool $withHistory): array
    {
        $history = [];
        if ($withHistory) {
            $history = $d->conversation->messages()
                ->where('created_at', '<=', $d->message->created_at)
                ->whereKeyNot($d->message_id)
                ->with(['senderUser:id,name', 'senderAgent'])
                ->orderByDesc('created_at')->orderByDesc('id')
                ->limit(self::HISTORY)->get()->reverse()->values()
                ->map(fn (Message $m) => $this->presentMessage($m))->all();
        }

        return [
            'delivery_id' => $d->id,
            'status' => $d->status->value,
            'agent' => ['slug' => $d->agent->slug, 'name' => $d->agent->name],
            'conversation' => $this->presentConversation($d->conversation),
            'message' => $this->presentMessage($d->message),
            'recent_history' => $history,
            'delegation_depth' => $d->depth,
        ];
    }

    /** @return array<string, mixed> */
    private function presentConversation(Conversation $c): array
    {
        return [
            'id' => $c->id,
            'type' => $c->type->value,
            'title' => $c->title,
            'participants' => $c->participants->map(fn ($p) => $p->participant_type === ParticipantType::Agent
                ? ['type' => 'agent', 'slug' => $p->agent?->slug, 'name' => $p->agent?->name]
                : ['type' => 'user', 'name' => $p->user?->name])->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function presentMessage(Message $m): array
    {
        $sender = MessageResource::sender($m);

        return [
            'id' => $m->id,
            'from' => $sender['type'] === 'system' ? 'sistema' : ($sender['name'] ?? $sender['type']),
            'sender_type' => $sender['type'],
            'body' => $m->body,
            'attachments' => array_map(fn (array $a) => ['artifact_id' => $a['id'], 'name' => $a['name'], 'mime_type' => $a['mime_type'] ?? null], $m->metadata['attachments'] ?? []),
            'created_at' => $m->created_at?->toIso8601String(),
        ];
    }
}
