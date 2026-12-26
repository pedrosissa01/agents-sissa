<?php

namespace App\Models;

use App\Enums\ConversationType;
use App\Enums\ParticipantType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * @property string $id
 * @property string $organization_id
 * @property ConversationType $type
 * @property string|null $title
 * @property string|null $direct_key
 * @property string|null $last_message_id
 * @property string|null $created_by
 * @property Carbon|null $last_message_at
 * @property Carbon|null $created_at
 */
#[Fillable(['organization_id', 'type', 'title', 'direct_key', 'created_by', 'last_message_id', 'last_message_at'])]
class Conversation extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return [
            'type' => ConversationType::class,
            'last_message_at' => 'datetime',
        ];
    }

    /** @return HasMany<ConversationParticipant, $this> */
    public function participants(): HasMany
    {
        return $this->hasMany(ConversationParticipant::class);
    }

    /** @return HasMany<Message, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    /** @return BelongsTo<Message, $this> */
    public function lastMessage(): BelongsTo
    {
        return $this->belongsTo(Message::class, 'last_message_id');
    }

    /**
     * Conversas visíveis para o usuário: mesma organização E usuário participante.
     *
     * @param  Builder<Conversation>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user, string $organizationId): void
    {
        $query->where('organization_id', $organizationId)
            ->whereHas('participants', fn (Builder $q) => $q
                ->where('participant_type', ParticipantType::User->value)
                ->where('participant_id', $user->getKey()));
    }

    public function hasUser(User $user): bool
    {
        return $this->participants()
            ->where('participant_type', ParticipantType::User->value)
            ->where('participant_id', $user->getKey())
            ->exists();
    }

    /** @return Collection<int, string> */
    public function agentIds(): Collection
    {
        return $this->participants()
            ->where('participant_type', ParticipantType::Agent->value)
            ->pluck('participant_id');
    }

    /** @return Collection<int, string> */
    public function userIds(): Collection
    {
        return $this->participants()
            ->where('participant_type', ParticipantType::User->value)
            ->pluck('participant_id');
    }
}
