<?php

namespace App\Models;

use App\Enums\ActorType;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $organization_id
 * @property string $project_id
 * @property string|null $command_id
 * @property string|null $step_key
 * @property string $kind work|checkpoint
 * @property int|null $timeout_minutes
 * @property int $max_attempts
 * @property int $attempts
 * @property int $number
 * @property string|null $parent_id
 * @property string $title
 * @property string|null $description
 * @property TaskStatus $status
 * @property TaskPriority $priority
 * @property string|null $assignee_agent_id
 * @property array<int, array{text: string, done: bool}> $acceptance_criteria
 * @property int $progress
 * @property string|null $result
 * @property Carbon|null $due_at
 * @property Carbon|null $started_at
 * @property Carbon|null $completed_at
 * @property ActorType $created_by_type
 * @property string|null $created_by_id
 * @property string|null $source_message_id
 * @property int $position
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['organization_id', 'project_id', 'command_id', 'step_key', 'kind', 'timeout_minutes', 'max_attempts', 'attempts', 'number', 'parent_id', 'title', 'description', 'status', 'priority', 'assignee_agent_id', 'acceptance_criteria', 'progress', 'result', 'due_at', 'started_at', 'completed_at', 'created_by_type', 'created_by_id', 'source_message_id', 'position'])]
class Task extends Model
{
    use HasUuids;

    protected $attributes = ['status' => 'backlog', 'priority' => 'medium', 'acceptance_criteria' => '[]', 'progress' => 0, 'position' => 0, 'kind' => 'work', 'max_attempts' => 1, 'attempts' => 0];

    protected function casts(): array
    {
        return [
            'status' => TaskStatus::class,
            'priority' => TaskPriority::class,
            'created_by_type' => ActorType::class,
            'acceptance_criteria' => 'array',
            'progress' => 'integer',
            'number' => 'integer',
            'position' => 'integer',
            'timeout_minutes' => 'integer',
            'max_attempts' => 'integer',
            'attempts' => 'integer',
            'due_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function identifier(): string
    {
        return ($this->project->key ?? 'T').'-'.$this->number;
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class)->withTrashed();
    }

    /** @return BelongsTo<Command, $this> */
    public function command(): BelongsTo
    {
        return $this->belongsTo(Command::class);
    }

    /** @return BelongsTo<Task, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Task::class, 'parent_id');
    }

    /** @return HasMany<Task, $this> */
    public function subtasks(): HasMany
    {
        return $this->hasMany(Task::class, 'parent_id')->orderBy('number');
    }

    /** @return BelongsTo<Agent, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'assignee_agent_id')->withTrashed();
    }

    /** @return BelongsToMany<Agent, $this> */
    public function collaborators(): BelongsToMany
    {
        return $this->belongsToMany(Agent::class, 'task_collaborators');
    }

    /**
     * Tarefas das quais esta depende.
     *
     * @return BelongsToMany<Task, $this>
     */
    public function dependencies(): BelongsToMany
    {
        return $this->belongsToMany(Task::class, 'task_dependencies', 'task_id', 'depends_on_id');
    }

    /**
     * Tarefas que dependem desta.
     *
     * @return BelongsToMany<Task, $this>
     */
    public function dependents(): BelongsToMany
    {
        return $this->belongsToMany(Task::class, 'task_dependencies', 'depends_on_id', 'task_id');
    }

    /** @return HasMany<TaskComment, $this> */
    public function comments(): HasMany
    {
        return $this->hasMany(TaskComment::class)->orderBy('created_at');
    }

    /** @return HasMany<TaskEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(TaskEvent::class)->orderBy('created_at');
    }

    /** @param Builder<Task> $query */
    public function scopeForOrganization(Builder $query, string $organizationId): void
    {
        $query->where('organization_id', $organizationId);
    }
}
