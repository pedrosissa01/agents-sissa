<?php

namespace App\Models;

use App\Enums\ActorType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Histórico imutável de alterações de uma tarefa.
 *
 * @property string $id
 * @property string $task_id
 * @property ActorType $actor_type
 * @property string|null $actor_id
 * @property string $field
 * @property mixed $from
 * @property mixed $to
 * @property Carbon|null $created_at
 */
#[Fillable(['task_id', 'actor_type', 'actor_id', 'field', 'from', 'to'])]
class TaskEvent extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['actor_type' => ActorType::class, 'from' => 'json', 'to' => 'json', 'created_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function actorUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /** @return BelongsTo<Agent, $this> */
    public function actorAgent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'actor_id')->withTrashed();
    }
}
