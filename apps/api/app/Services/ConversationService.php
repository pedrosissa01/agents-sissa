<?php

namespace App\Services;

use App\Enums\ActorType;
use App\Enums\AgentStatus;
use App\Enums\ConversationType;
use App\Enums\DeliveryStatus;
use App\Enums\ParticipantType;
use App\Events\ConversationUpdated;
use App\Events\MessageCreated;
use App\Events\MessageUpdated;
use App\Models\Agent;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageDelivery;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Regras de conversas. Assume que autorização (organização/participação) já
 * foi verificada pelo chamador (Policy + Form Request).
 */
class ConversationService
{
    public function __construct(private readonly ActivityLogger $activity) {}

    /** Conversa direta única por (usuário, agente) dentro da organização. */
    public function direct(User $user, Agent $agent): Conversation
    {
        $key = $user->getKey().':'.$agent->getKey();

        return DB::transaction(function () use ($user, $agent, $key) {
            $conversation = Conversation::query()->firstOrCreate(
                ['organization_id' => $agent->organization_id, 'direct_key' => $key],
                ['type' => ConversationType::Direct, 'created_by' => $user->getKey()],
            );

            if ($conversation->wasRecentlyCreated) {
                $conversation->participants()->createMany([
                    ['participant_type' => ParticipantType::User, 'participant_id' => $user->getKey(), 'role' => 'admin'],
                    ['participant_type' => ParticipantType::Agent, 'participant_id' => $agent->getKey(), 'role' => 'member'],
                ]);
                $this->activity->byUser($user, 'conversation.direct_created', $conversation, ['agent' => $agent->name], $agent->organization_id);
            }

            return $conversation;
        });
    }

    /** @param Collection<int, Agent> $agents */
    public function createGroup(User $user, string $organizationId, string $title, Collection $agents): Conversation
    {
        return DB::transaction(function () use ($user, $organizationId, $title, $agents) {
            $conversation = Conversation::query()->create([
                'organization_id' => $organizationId,
                'type' => ConversationType::Group,
                'title' => $title,
                'created_by' => $user->getKey(),
            ]);

            $conversation->participants()->create([
                'participant_type' => ParticipantType::User,
                'participant_id' => $user->getKey(),
                'role' => 'admin',
                'last_read_at' => now(),
            ]);
            foreach ($agents as $agent) {
                $conversation->participants()->create(['participant_type' => ParticipantType::Agent, 'participant_id' => $agent->getKey()]);
            }

            $this->systemMessage($conversation, "{$user->name} criou o grupo “{$title}”");
            if ($agents->isNotEmpty()) {
                $this->systemMessage($conversation, "{$user->name} adicionou ".$this->names($agents));
            }

            $this->activity->byUser($user, 'conversation.group_created', $conversation, ['title' => $title], $organizationId);

            return $conversation;
        });
    }

    /** @param Collection<int, Agent> $agents */
    public function addAgents(Conversation $conversation, User $user, Collection $agents): void
    {
        DB::transaction(function () use ($conversation, $user, $agents) {
            $existing = $conversation->agentIds();
            $new = $agents->reject(fn (Agent $a) => $existing->contains($a->getKey()))->values();

            foreach ($new as $agent) {
                $conversation->participants()->create(['participant_type' => ParticipantType::Agent, 'participant_id' => $agent->getKey()]);
            }

            if ($new->isNotEmpty()) {
                $this->systemMessage($conversation, "{$user->name} adicionou ".$this->names($new));
                ConversationUpdated::dispatch($conversation->getKey(), $conversation->userIds()->all());
            }
        });
    }

    public function removeAgent(Conversation $conversation, User $user, Agent $agent): void
    {
        DB::transaction(function () use ($conversation, $user, $agent) {
            $deleted = $conversation->participants()
                ->where('participant_type', ParticipantType::Agent->value)
                ->where('participant_id', $agent->getKey())
                ->delete();

            if ($deleted > 0) {
                MessageDelivery::query()
                    ->where('conversation_id', $conversation->getKey())
                    ->where('agent_id', $agent->getKey())
                    ->whereIn('status', [DeliveryStatus::Pending->value, DeliveryStatus::Claimed->value])
                    ->update(['status' => DeliveryStatus::Dismissed->value, 'note' => 'Agente removido do grupo.', 'updated_at' => now()]);
                $this->systemMessage($conversation, "{$user->name} removeu {$agent->name}");
                ConversationUpdated::dispatch($conversation->getKey(), $conversation->userIds()->all());
            }
        });
    }

    public function rename(Conversation $conversation, User $user, string $title): void
    {
        DB::transaction(function () use ($conversation, $user, $title) {
            $conversation->update(['title' => $title]);
            $this->systemMessage($conversation, "{$user->name} renomeou o grupo para “{$title}”");
            ConversationUpdated::dispatch($conversation->getKey(), $conversation->userIds()->all());
        });
    }

    /** Profundidade máxima de colaboração agente → agente (prevenção de loops). */
    public const MAX_DELEGATION_DEPTH = 3;

    /** Máximo de agentes acionados por uma única resposta de agente (limita o fan-out). */
    public const MAX_DELEGATION_FANOUT = 3;

    /** @param array<string, mixed> $extraMetadata */
    public function postUserMessage(Conversation $conversation, User $user, string $body, ?string $replyToId = null, array $extraMetadata = []): Message
    {
        return DB::transaction(function () use ($conversation, $user, $body, $replyToId, $extraMetadata) {
            $mentions = $this->mentions($conversation, $body);
            $message = $this->store($conversation, ActorType::User, $user->getKey(), $body, $replyToId, ['mentions' => $mentions, ...$extraMetadata], false);

            $this->createDeliveries($message, $this->addressees($conversation, $mentions), 0);
            $this->markRead($conversation, $user);

            MessageCreated::dispatch($message->load('deliveries.agent'), $conversation->userIds()->all());

            return $message;
        });
    }

    /**
     * Resposta de um agente a uma entrega (via MCP). Menções a outros agentes do
     * grupo geram novas entregas, até MAX_DELEGATION_DEPTH.
     */
    public function replyAsAgent(MessageDelivery $delivery, string $body, ?int $tokenId = null): Message
    {
        return DB::transaction(function () use ($delivery, $body, $tokenId) {
            $delivery = $this->lockActionable($delivery, $tokenId);
            $conversation = $delivery->conversation;
            $agent = $delivery->agent;
            $isGroup = $conversation->type === ConversationType::Group;

            $mentions = array_values(array_diff($this->mentions($conversation, $body), [$agent->getKey()]));
            $reply = $this->store($conversation, ActorType::Agent, $agent->getKey(), $body, $isGroup ? $delivery->message_id : null, [
                'mentions' => $mentions,
                'in_reply_to_delivery' => $delivery->getKey(),
            ], false);

            $delivery->update(['status' => DeliveryStatus::Replied, 'reply_message_id' => $reply->getKey()]);

            $nextDepth = $delivery->depth + 1;
            if ($isGroup && $mentions !== [] && $nextDepth <= self::MAX_DELEGATION_DEPTH) {
                $this->createDeliveries($reply, array_slice($mentions, 0, self::MAX_DELEGATION_FANOUT), $nextDepth);
            }

            $agent->transitionTo(AgentStatus::Available);

            $userIds = $conversation->userIds()->all();
            MessageCreated::dispatch($reply->load('deliveries.agent'), $userIds);
            MessageUpdated::dispatch($delivery->message, $userIds);

            return $reply;
        });
    }

    /** Mensagem proativa de um agente participante (sem entrega associada). */
    public function postAgentMessage(Conversation $conversation, Agent $agent, string $body): Message
    {
        return DB::transaction(function () use ($conversation, $agent, $body) {
            $message = $this->store($conversation, ActorType::Agent, $agent->getKey(), $body, null, ['mentions' => []]);
            $agent->transitionTo(AgentStatus::Available);

            return $message;
        });
    }

    public function claim(MessageDelivery $delivery, int $tokenId): MessageDelivery
    {
        return DB::transaction(function () use ($delivery, $tokenId) {
            $delivery = MessageDelivery::query()->lockForUpdate()->findOrFail($delivery->getKey());
            abort_unless($delivery->isClaimable(), 409, 'Esta mensagem já está sendo atendida ou foi concluída.');
            abort_if($delivery->agent->status === AgentStatus::Paused, 409, "{$delivery->agent->name} está pausado.");
            abort_unless($this->isParticipant($delivery), 409, "{$delivery->agent->name} não participa mais desta conversa.");

            $delivery->update(['status' => DeliveryStatus::Claimed, 'claimed_at' => now(), 'claimed_by_token_id' => $tokenId]);
            $delivery->agent->transitionTo(AgentStatus::Working);
            MessageUpdated::dispatch($delivery->message, $delivery->conversation->userIds()->all());

            return $delivery;
        });
    }

    public function dismiss(MessageDelivery $delivery, ?string $note, ?int $tokenId = null): void
    {
        DB::transaction(function () use ($delivery, $note, $tokenId) {
            $delivery = $this->lockActionable($delivery, $tokenId, requireParticipant: false);
            $delivery->update(['status' => DeliveryStatus::Dismissed, 'note' => $note]);
            $delivery->agent->transitionTo(AgentStatus::Available);
            MessageUpdated::dispatch($delivery->message, $delivery->conversation->userIds()->all());
        });
    }

    /**
     * Destinatários de uma mensagem do usuário: na conversa direta, o agente; no grupo,
     * os mencionados — ou Atlas (orquestrador) se ninguém for mencionado — ou, sem Atlas, todos.
     *
     * @param  array<int, string>  $mentions
     * @return array<int, string>
     */
    public function addressees(Conversation $conversation, array $mentions): array
    {
        $agentIds = $conversation->agentIds()->all();

        if ($conversation->type === ConversationType::Direct || $mentions !== []) {
            return $conversation->type === ConversationType::Direct ? $agentIds : $mentions;
        }

        $atlas = Agent::query()->whereIn('id', $agentIds)->where('slug', 'atlas')->value('id');

        return $atlas ? [$atlas] : $agentIds;
    }

    /**
     * Trava a entrega e revalida o estado (evita respostas/dispensas duplicadas em
     * chamadas concorrentes ou repetidas). Reivindicação de outra sessão, ainda
     * válida, bloqueia a ação.
     */
    private function lockActionable(MessageDelivery $delivery, ?int $tokenId, bool $requireParticipant = true): MessageDelivery
    {
        $locked = MessageDelivery::query()->lockForUpdate()->findOrFail($delivery->getKey());

        abort_if(in_array($locked->status, [DeliveryStatus::Replied, DeliveryStatus::Dismissed], true), 409, 'Esta mensagem já foi respondida ou dispensada.');
        abort_if(
            $locked->status === DeliveryStatus::Claimed && $locked->claimed_by_token_id !== $tokenId && ! $locked->isClaimable(),
            409,
            'Esta mensagem está sendo atendida por outra sessão.',
        );
        abort_if($requireParticipant && ! $this->isParticipant($locked), 409, 'O agente não participa mais desta conversa.');

        return $locked;
    }

    private function isParticipant(MessageDelivery $delivery): bool
    {
        return $delivery->conversation->participants()
            ->where('participant_type', ParticipantType::Agent->value)
            ->where('participant_id', $delivery->agent_id)
            ->exists();
    }

    /** @param array<int, string> $agentIds */
    private function createDeliveries(Message $message, array $agentIds, int $depth): void
    {
        foreach (array_unique($agentIds) as $agentId) {
            $message->deliveries()->firstOrCreate(
                ['agent_id' => $agentId],
                ['conversation_id' => $message->conversation_id, 'depth' => $depth],
            );
        }
    }

    public function markRead(Conversation $conversation, User $user): void
    {
        $conversation->participants()
            ->where('participant_type', ParticipantType::User->value)
            ->where('participant_id', $user->getKey())
            ->update(['last_read_at' => now()]);
    }

    /**
     * IDs dos agentes participantes mencionados com @nome ou @slug.
     *
     * @return array<int, string>
     */
    public function mentions(Conversation $conversation, string $body): array
    {
        $agents = Agent::query()->whereIn('id', $conversation->agentIds())->get(['id', 'name', 'slug']);

        return $agents->filter(function (Agent $agent) use ($body) {
            $names = array_unique([preg_quote($agent->name, '/'), preg_quote($agent->slug, '/')]);

            return preg_match('/(^|[\s(])@('.implode('|', $names).')(?![\p{L}\p{N}_])/iu', $body) === 1;
        })->pluck('id')->values()->all();
    }

    private function systemMessage(Conversation $conversation, string $body): Message
    {
        return $this->store($conversation, ActorType::System, null, $body);
    }

    /** @param array<string, mixed> $metadata */
    private function store(Conversation $conversation, ActorType $type, ?string $senderId, string $body, ?string $replyToId = null, array $metadata = [], bool $broadcast = true): Message
    {
        $message = $conversation->messages()->create([
            'sender_type' => $type,
            'sender_id' => $senderId,
            'body' => $body,
            'reply_to_id' => $replyToId,
            'metadata' => $metadata,
        ]);

        $conversation->forceFill(['last_message_id' => $message->getKey(), 'last_message_at' => $message->created_at])->save();

        if ($broadcast) {
            MessageCreated::dispatch($message, $conversation->userIds()->all());
        }

        return $message;
    }

    /** @param Collection<int, Agent> $agents */
    private function names(Collection $agents): string
    {
        $names = $agents->pluck('name');

        return $names->count() > 1
            ? $names->slice(0, -1)->implode(', ').' e '.$names->last()
            : (string) $names->first();
    }
}
