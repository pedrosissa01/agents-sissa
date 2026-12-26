<?php

namespace App\Http\Resources;

use App\Enums\ActorType;
use App\Models\Message;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

/** @mixin Message */
class MessageResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'conversation_id' => $this->conversation_id,
            'sender' => self::sender($this->resource),
            'body' => $this->body,
            'reply_to' => $this->replyTo ? [
                'id' => $this->replyTo->id,
                'excerpt' => Str::limit($this->replyTo->body, 140),
                'sender' => self::sender($this->replyTo),
            ] : null,
            'mentions' => $this->metadata['mentions'] ?? [],
            'attachments' => array_map(fn (array $a) => [...$a, 'download_url' => "/api/artifacts/{$a['id']}/download"], $this->metadata['attachments'] ?? []),
            'deliveries' => $this->whenLoaded('deliveries', fn () => $this->deliveries->map(fn ($d) => [
                'agent_id' => $d->agent_id,
                'agent_name' => $d->agent?->name,
                'status' => $d->status->value,
            ])->values()->all(), []),
            'edited_at' => $this->edited_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }

    /** @return array{type: string, id: string|null, name: string|null, avatar_url: string|null} */
    public static function sender(Message $message): array
    {
        return match ($message->sender_type) {
            ActorType::User => ['type' => 'user', 'id' => $message->sender_id, 'name' => $message->senderUser?->name, 'avatar_url' => null],
            ActorType::Agent => ['type' => 'agent', 'id' => $message->sender_id, 'name' => $message->senderAgent?->name, 'avatar_url' => $message->senderAgent?->avatar_path],
            ActorType::System => ['type' => 'system', 'id' => null, 'name' => null, 'avatar_url' => null],
        };
    }
}
