<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Pedido orquestrado (ao Atlas ou execução de workflow). As etapas são tarefas.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $project_id
 * @property string|null $workflow_id
 * @property int|null $workflow_version
 * @property string|null $requested_by
 * @property string $title
 * @property string $request
 * @property string $status awaiting_plan|running|awaiting_report|completed|failed|cancelled
 * @property int $max_parallel
 * @property string|null $plan_summary
 * @property string|null $report
 * @property Carbon|null $planned_at
 * @property Carbon|null $completed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['organization_id', 'project_id', 'workflow_id', 'workflow_version', 'requested_by', 'title', 'request', 'status', 'max_parallel', 'plan_summary', 'report', 'planned_at', 'completed_at'])]
class Command extends Model
{
    use HasUuids;

    public const MAX_STEPS = 20;

    protected $attributes = ['status' => 'awaiting_plan', 'max_parallel' => 3];

    protected function casts(): array
    {
        return ['max_parallel' => 'integer', 'planned_at' => 'datetime', 'completed_at' => 'datetime'];
    }

    /** @return HasMany<Task, $this> */
    public function steps(): HasMany
    {
        return $this->hasMany(Task::class)->orderBy('number');
    }

    /** @return HasMany<CommandUpdate, $this> */
    public function updates(): HasMany
    {
        return $this->hasMany(CommandUpdate::class)->orderBy('created_at');
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class)->withTrashed();
    }

    /** @return BelongsTo<Workflow, $this> */
    public function workflow(): BelongsTo
    {
        return $this->belongsTo(Workflow::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
