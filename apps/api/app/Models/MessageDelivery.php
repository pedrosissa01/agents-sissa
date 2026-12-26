<?php

namespace App\Models;

use App\Enums\DeliveryStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Mensagem que um agente precisa atender (fila consumida via MCP).
 *
 * @property string $id
 * @property string $conversation_id
 * @property string $message_id
 * @property string $agent_id
 * @property DeliveryStatus $status
 * @property int $depth
 * @property Carbon|null $claimed_at
 * @property int|null $claimed_by_token_id
 * @property string|null $reply_message_id
 * @property string|null $note
 * @property Carbon|null $created_at
 */
#[Fillable(['conversation_id', 'message_id', 'agent_id', 'status', 'depth', 'claimed_at', 'claimed_by_token_id', 'reply_message_id', 'note'])]
class MessageDelivery extends Model
{
    use HasUuids;

    /** Tempo após o qual uma reivindicação não concluída volta para a fila. */
    public const CLAIM_TTL_MINUTES = 15;

    protected $attributes = ['status' => 'pending', 'depth' => 0];

    protected function casts(): array
    {
        return [
            'status' => DeliveryStatus::class,
            'depth' => 'integer',
            'claimed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Message, $this> */
    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }

    /** @return BelongsTo<Agent, $this> */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class)->withTrashed();
    }

    /** @return BelongsTo<Conversation, $this> */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function isClaimable(): bool
    {
        return $this->status === DeliveryStatus::Pending
            || ($this->status === DeliveryStatus::Claimed && $this->claimed_at?->lt(now()->subMinutes(self::CLAIM_TTL_MINUTES)));
    }
}
