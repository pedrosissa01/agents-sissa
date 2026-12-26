<?php

namespace App\Http\Controllers\Api;

use App\Enums\ParticipantType;
use App\Http\Controllers\Controller;
use App\Http\Requests\AddAgentsRequest;
use App\Http\Requests\StoreGroupRequest;
use App\Http\Resources\ConversationResource;
use App\Models\Agent;
use App\Models\Conversation;
use App\Services\ConversationService;
use App\Support\CurrentOrganization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

class ConversationController extends Controller
{
    public function __construct(private readonly ConversationService $service) {}

    public function index(Request $request, CurrentOrganization $current): AnonymousResourceCollection
    {
        $conversations = $this->query($request, $current)
            ->orderByDesc('last_message_at')
            ->orderByDesc('created_at')
            ->limit(200)
            ->get();

        return ConversationResource::collection($conversations);
    }

    public function show(Request $request, CurrentOrganization $current, Conversation $conversation): ConversationResource
    {
        Gate::authorize('view', $conversation);

        return new ConversationResource($this->query($request, $current)->findOrFail($conversation->getKey()));
    }

    /** Abre (ou cria) a conversa direta com um agente. */
    public function direct(Request $request, CurrentOrganization $current, string $agent): ConversationResource
    {
        $model = Agent::query()->forOrganization($current->id())->whereKey($agent)->firstOrFail();
        $conversation = $this->service->direct($request->user(), $model);

        return new ConversationResource($this->query($request, $current)->findOrFail($conversation->getKey()));
    }

    public function storeGroup(StoreGroupRequest $request, CurrentOrganization $current): ConversationResource
    {
        $agents = $this->agentsInOrder($current, $request->validated('agent_ids'));

        $conversation = $this->service->createGroup($request->user(), $current->id(), $request->validated('title'), $agents);

        return new ConversationResource($this->query($request, $current)->findOrFail($conversation->getKey()));
    }

    public function update(Request $request, CurrentOrganization $current, Conversation $conversation): ConversationResource
    {
        Gate::authorize('manage', $conversation);
        $data = $request->validate(['title' => ['required', 'string', 'min:1', 'max:120']]);

        $this->service->rename($conversation, $request->user(), $data['title']);

        return new ConversationResource($this->query($request, $current)->findOrFail($conversation->getKey()));
    }

    public function addAgents(AddAgentsRequest $request, CurrentOrganization $current, Conversation $conversation): ConversationResource
    {
        $agents = $this->agentsInOrder($current, $request->validated('agent_ids'));

        $this->service->addAgents($conversation, $request->user(), $agents);

        return new ConversationResource($this->query($request, $current)->findOrFail($conversation->getKey()));
    }

    public function removeAgent(Request $request, CurrentOrganization $current, Conversation $conversation, string $agent): ConversationResource
    {
        Gate::authorize('manage', $conversation);
        $model = Agent::withTrashed()->forOrganization($current->id())->whereKey($agent)->firstOrFail();

        $this->service->removeAgent($conversation, $request->user(), $model);

        return new ConversationResource($this->query($request, $current)->findOrFail($conversation->getKey()));
    }

    public function read(Request $request, Conversation $conversation): Response
    {
        Gate::authorize('view', $conversation);
        $this->service->markRead($conversation, $request->user());

        return response()->noContent();
    }

    /**
     * Agentes da organização na ordem escolhida pelo usuário.
     *
     * @param  array<int, string>  $ids
     * @return Collection<int, Agent>
     */
    private function agentsInOrder(CurrentOrganization $current, array $ids): Collection
    {
        $agents = Agent::query()->forOrganization($current->id())->whereIn('id', $ids)->get()->keyBy('id');

        return collect($ids)->map(fn (string $id) => $agents->get($id))->filter()->values();
    }

    /** @return Builder<Conversation> */
    private function query(Request $request, CurrentOrganization $current): Builder
    {
        $userId = $request->user()->getKey();

        return Conversation::query()
            ->visibleTo($request->user(), $current->id())
            ->with(['participants.agent', 'participants.user:id,name', 'lastMessage.senderUser:id,name', 'lastMessage.senderAgent'])
            ->withCount(['messages as unread_count' => fn (Builder $q) => $q
                ->where(fn (Builder $w) => $w->where('sender_type', '!=', 'user')->orWhere('sender_id', '!=', $userId))
                ->where('sender_type', '!=', 'system')
                ->whereRaw('messages.created_at > coalesce((select last_read_at from conversation_participants cp where cp.conversation_id = messages.conversation_id and cp.participant_type = ? and cp.participant_id = ?), \'-infinity\')', [ParticipantType::User->value, $userId]),
            ]);
    }
}
