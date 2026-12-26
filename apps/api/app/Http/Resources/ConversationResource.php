<?php

namespace App\Http\Resources;

use App\Enums\ConversationType;
use App\Enums\ParticipantType;
use App\Models\Conversation;
use App\Models\ConversationParticipant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

/**
 * Espera `participants.agent`, `participants.user`, `lastMessage` carregados
 * e o atributo `unread_count` (withCount).
 *
 * @mixin Conversation
 */
class ConversationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $agentParticipant = $this->type === ConversationType::Direct
            ? $this->participants->first(fn (ConversationParticipant $p) => $p->participant_type === ParticipantType::Agent)
            : null;

        $last = $this->lastMessage;

        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'title' => $agentParticipant?->agent->name ?? $this->title,
            'avatar_url' => $agentParticipant?->agent?->avatar_path,
            'participants' => ParticipantResource::collection($this->participants),
            'last_message' => $last ? [
                'id' => $last->id,
                'excerpt' => Str::limit($last->body, 120),
                'sender' => MessageResource::sender($last),
                'created_at' => $last->created_at?->toIso8601String(),
            ] : null,
            'unread_count' => (int) ($this->getAttribute('unread_count') ?? 0),
            'last_message_at' => $this->last_message_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
