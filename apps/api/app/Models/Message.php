<?php

namespace App\Models;

use App\Enums\ActorType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $conversation_id
 * @property ActorType $sender_type
 * @property string|null $sender_id
 * @property string $body
 * @property string|null $reply_to_id
 * @property array<string, mixed> $metadata
 * @property Carbon|null $edited_at
 * @property Carbon|null $created_at
 */
#[Fillable(['conversation_id', 'sender_type', 'sender_id', 'body', 'reply_to_id', 'metadata', 'edited_at'])]
class Message extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return [
            'sender_type' => ActorType::class,
            'metadata' => 'array',
            'edited_at' => 'datetime',
        ];
    }

    /** @return HasMany<MessageDelivery, $this> */
    public function deliveries(): HasMany
    {
        return $this->hasMany(MessageDelivery::class);
    }

    /** @return BelongsTo<Conversation, $this> */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    /** @return BelongsTo<Message, $this> */
    public function replyTo(): BelongsTo
    {
        return $this->belongsTo(Message::class, 'reply_to_id');
    }

    /** @return BelongsTo<User, $this> */
    public function senderUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    /** @return BelongsTo<Agent, $this> */
    public function senderAgent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'sender_id')->withTrashed();
    }
}
