<?php

namespace App\Models;

use App\Enums\AgentStatus;
use App\Events\AgentStatusUpdated;
use Database\Factories\AgentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $organization_id
 * @property string $slug
 * @property string $name
 * @property string $role_title
 * @property string|null $avatar_path
 * @property string $description
 * @property string|null $personality
 * @property array<int, string> $specialties
 * @property string|null $preferred_model
 * @property string $provider
 * @property int $autonomy_level
 * @property int $max_concurrency
 * @property AgentStatus $status
 * @property string|null $current_version_id
 * @property bool $is_system
 * @property Carbon|null $last_activity_at
 */
#[Fillable(['organization_id', 'slug', 'name', 'role_title', 'avatar_path', 'description', 'personality', 'specialties', 'preferred_model', 'provider', 'autonomy_level', 'max_concurrency', 'status', 'is_system'])]
class Agent extends Model
{
    /** @use HasFactory<AgentFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    /** Espelha os defaults do banco (modelo recém-criado já os possui em memória). */
    protected $attributes = [
        'specialties' => '[]',
        'provider' => 'claude_code',
        'autonomy_level' => 1,
        'max_concurrency' => 1,
        'status' => 'offline',
        'is_system' => false,
    ];

    protected function casts(): array
    {
        return [
            'specialties' => 'array',
            'status' => AgentStatus::class,
            'is_system' => 'boolean',
            'autonomy_level' => 'integer',
            'max_concurrency' => 'integer',
            'last_activity_at' => 'datetime',
        ];
    }

    /** @return HasMany<AgentVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(AgentVersion::class);
    }

    /** @return BelongsToMany<Project, $this> */
    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class, 'project_agents')->withPivot('created_at');
    }

    /** @return BelongsTo<AgentVersion, $this> */
    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(AgentVersion::class, 'current_version_id');
    }

    /** @param Builder<Agent> $query */
    public function scopeForOrganization(Builder $query, string $organizationId): void
    {
        $query->where('organization_id', $organizationId);
    }

    /** Atualiza o status operacional e notifica a interface em tempo real (somente se mudou). */
    public function transitionTo(AgentStatus $status): void
    {
        $changed = $this->status !== $status;
        $this->forceFill(['status' => $status, 'last_activity_at' => now()])->save();

        if ($changed) {
            AgentStatusUpdated::dispatch($this->organization_id, $this->getKey(), $status->value);
        }
    }

    /**
     * Cria uma nova versão imutável de prompt/configuração e a torna atual.
     *
     * @param  array<string, mixed>  $settings
     */
    public function publishVersion(string $systemPrompt, ?string $instructions = null, array $settings = [], ?User $by = null): AgentVersion
    {
        $next = (int) $this->versions()->max('version') + 1;

        $version = $this->versions()->create([
            'version' => $next,
            'system_prompt' => $systemPrompt,
            'instructions' => $instructions,
            'settings' => $settings,
            'created_by' => $by?->getKey(),
        ]);

        $this->forceFill(['current_version_id' => $version->getKey()])->save();

        return $version;
    }
}
