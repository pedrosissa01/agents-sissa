<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Versão imutável de prompt e configuração de um agente.
 *
 * @property string $id
 * @property string $agent_id
 * @property int $version
 * @property string $system_prompt
 * @property string|null $instructions
 * @property array<string, mixed> $settings
 * @property Carbon|null $created_at
 */
#[Fillable(['version', 'system_prompt', 'instructions', 'settings', 'created_by'])]
class AgentVersion extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['settings' => 'array', 'version' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<Agent, $this> */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }
}
