<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Metadados da conversa mudaram (título, participantes). O cliente recarrega a conversa.
 */
class ConversationUpdated implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable;

    /** @param array<int, string> $userIds */
    public function __construct(public string $conversationId, public array $userIds) {}

    /** @return array<int, PrivateChannel> */
    public function broadcastOn(): array
    {
        return array_map(fn (string $id) => new PrivateChannel('App.Models.User.'.$id), $this->userIds);
    }

    public function broadcastAs(): string
    {
        return 'conversation.updated';
    }

    /** @return array<string, string> */
    public function broadcastWith(): array
    {
        return ['conversation_id' => $this->conversationId];
    }
}
