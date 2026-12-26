<?php

namespace App\Models;

use App\Enums\ActorType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $organization_id
 * @property string $scope agent|project|organization|execution|conversation
 * @property string|null $agent_id
 * @property string|null $project_id
 * @property string|null $task_id
 * @property string|null $conversation_id
 * @property string $category
 * @property array<int, string> $tags
 * @property string $content
 * @property int $importance
 * @property ActorType $created_by_type
 * @property string|null $created_by_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['organization_id', 'scope', 'agent_id', 'project_id', 'task_id', 'conversation_id', 'category', 'tags', 'content', 'importance', 'created_by_type', 'created_by_id'])]
class Memory extends Model
{
    use HasUuids;

    public const SCOPES = ['agent', 'project', 'organization', 'execution', 'conversation'];

    public const CATEGORIES = ['preference', 'decision', 'requirement', 'architecture', 'fact', 'note', 'lesson'];

    protected $attributes = ['category' => 'note', 'tags' => '[]', 'importance' => 3];

    /** Colunas pesadas/internas fora da serialização padrão. */
    protected $hidden = ['search', 'embedding'];

    protected function casts(): array
    {
        return ['tags' => 'array', 'importance' => 'integer', 'created_by_type' => ActorType::class];
    }

    /**
     * Busca textual (full-text em português + correspondência parcial).
     *
     * @param  Builder<Memory>  $query
     */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        if (! $term) {
            return;
        }
        $like = '%'.addcslashes($term, '%_\\').'%';
        $query->where(fn (Builder $q) => $q
            ->whereRaw("search @@ websearch_to_tsquery('portuguese', ?)", [$term])
            ->orWhere('content', 'ilike', $like))
            ->orderByRaw("ts_rank(search, websearch_to_tsquery('portuguese', ?)) * importance desc", [$term]);
    }

    /** @return BelongsTo<Agent, $this> */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class)->withTrashed();
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class)->withTrashed();
    }

    /** @return BelongsTo<Task, $this> */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }
}
