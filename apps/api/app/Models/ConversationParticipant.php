<?php

namespace App\Models;

use App\Enums\ParticipantType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $conversation_id
 * @property ParticipantType $participant_type
 * @property string $participant_id
 * @property string $role
 * @property Carbon|null $last_read_at
 */
#[Fillable(['conversation_id', 'participant_type', 'participant_id', 'role', 'last_read_at'])]
class ConversationParticipant extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return [
            'participant_type' => ParticipantType::class,
            'last_read_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Conversation, $this> */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    /** @return BelongsTo<Agent, $this> */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'participant_id')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'participant_id');
    }
}
