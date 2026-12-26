<?php

namespace App\Http\Resources;

use App\Enums\ActorType;
use App\Models\Approval;
use App\Models\Artifact;
use App\Models\Command;
use App\Models\CommandUpdate;
use App\Models\Task;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Command */
class CommandResource extends JsonResource
{
    public bool $detailed = false;

    public function detailed(): static
    {
        $this->detailed = true;

        return $this;
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $steps = $this->relationLoaded('steps') ? $this->steps : collect();
        $done = $steps->filter(fn (Task $t) => $t->status->value === 'done')->count();

        return [
            'id' => $this->id,
            'title' => $this->title,
            'request' => $this->request,
            'status' => $this->status,
            'project' => ['id' => $this->project->id, 'slug' => $this->project->slug, 'name' => $this->project->name, 'color' => $this->project->color, 'key' => $this->project->key],
            'workflow' => $this->workflow ? ['id' => $this->workflow->id, 'name' => $this->workflow->name, 'version' => $this->workflow_version] : null,
            'requested_by' => $this->requester?->name,
            'max_parallel' => $this->max_parallel,
            'plan_summary' => $this->plan_summary,
            'report' => $this->report,
            'progress' => ['done' => $done, 'total' => $steps->count()],
            'agents' => $steps->pluck('assignee')->filter()->unique('id')->map(fn ($a) => ['id' => $a->id, 'slug' => $a->slug, 'name' => $a->name, 'avatar_url' => $a->avatar_path])->values(),
            'steps' => $this->when($this->detailed, fn () => $steps->map(fn (Task $t) => [
                'id' => $t->id,
                'identifier' => $t->identifier(),
                'key' => $t->step_key,
                'kind' => $t->kind,
                'title' => $t->title,
                'description' => $t->description,
                'status' => $t->status->value,
                'progress' => $t->progress,
                'assignee' => $t->assignee ? ['id' => $t->assignee->id, 'slug' => $t->assignee->slug, 'name' => $t->assignee->name, 'avatar_url' => $t->assignee->avatar_path] : null,
                'depends_on' => $t->dependencies->pluck('step_key')->filter()->values(),
                'result' => $t->result,
                'attempts' => $t->attempts,
                'max_attempts' => $t->max_attempts,
                'started_at' => $t->started_at?->toIso8601String(),
                'completed_at' => $t->completed_at?->toIso8601String(),
            ])->values()),
            'updates' => $this->when($this->detailed, fn () => $this->updates->map(fn (CommandUpdate $u) => [
                'id' => $u->id,
                'author' => $u->author_type === ActorType::Agent ? $u->authorAgent?->name : ($u->authorUser->name ?? 'Sistema'),
                'author_type' => $u->author_type->value,
                'body' => $u->body,
                'created_at' => $u->created_at?->toIso8601String(),
            ])->values()),
            'approvals' => $this->when($this->detailed, fn () => Approval::query()->whereIn('task_id', $steps->pluck('id'))->latest()->get()
                ->map(fn (Approval $a) => ['id' => $a->id, 'title' => $a->title, 'status' => $a->effectiveStatus()->value, 'created_at' => $a->created_at?->toIso8601String()])),
            'artifacts' => $this->when($this->detailed, fn () => Artifact::query()->whereIn('task_id', $steps->pluck('id'))->latest()->get()
                ->map(fn (Artifact $a) => ['id' => $a->id, 'name' => $a->name, 'size' => $a->size, 'task_id' => $a->task_id, 'download_url' => "/api/artifacts/{$a->id}/download"])),
            'planned_at' => $this->planned_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
