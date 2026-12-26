<?php

namespace App\Http\Resources;

use App\Enums\ActorType;
use App\Models\Agent;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\TaskEvent;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Task */
class TaskResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $agent = fn (?Agent $a) => $a ? ['id' => $a->id, 'slug' => $a->slug, 'name' => $a->name, 'avatar_url' => $a->avatar_path] : null;
        $ref = fn (Task $t) => ['id' => $t->id, 'identifier' => $t->identifier(), 'title' => $t->title, 'status' => $t->status->value];

        return [
            'id' => $this->id,
            'identifier' => $this->identifier(),
            'number' => $this->number,
            'project' => ['id' => $this->project->id, 'key' => $this->project->key, 'slug' => $this->project->slug, 'name' => $this->project->name, 'color' => $this->project->color],
            'parent' => $this->whenLoaded('parent', fn () => $this->parent ? $ref($this->parent) : null),
            'title' => $this->title,
            'description' => $this->description,
            'status' => $this->status->value,
            'priority' => $this->priority->value,
            'assignee' => $agent($this->assignee),
            'collaborators' => $this->whenLoaded('collaborators', fn () => $this->collaborators->map($agent)->values()),
            'acceptance_criteria' => $this->acceptance_criteria,
            'progress' => $this->progress,
            'result' => $this->result,
            'due_at' => $this->due_at?->toIso8601String(),
            'started_at' => $this->started_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'created_by' => ['type' => $this->created_by_type->value, 'name' => $this->actorName($this->created_by_type, $this->created_by_id)],
            'source_message_id' => $this->source_message_id,
            'subtasks_count' => $this->whenCounted('subtasks'),
            'subtasks_done' => $this->whenHas('subtasks_done_count', fn () => (int) $this->getAttribute('subtasks_done_count')),
            'dependencies' => $this->whenLoaded('dependencies', fn () => $this->dependencies->map($ref)->values()),
            'dependents' => $this->whenLoaded('dependents', fn () => $this->dependents->map($ref)->values()),
            'subtasks' => $this->whenLoaded('subtasks', fn () => $this->subtasks->map(fn (Task $t) => [...$ref($t), 'assignee' => $agent($t->assignee)])->values()),
            'comments' => $this->whenLoaded('comments', fn () => $this->comments->map(fn (TaskComment $c) => [
                'id' => $c->id,
                'author' => ['type' => $c->author_type->value, 'name' => $c->author_type === ActorType::Agent ? $c->authorAgent?->name : $c->authorUser?->name, 'avatar_url' => $c->author_type === ActorType::Agent ? $c->authorAgent?->avatar_path : null],
                'body' => $c->body,
                'kind' => $c->kind,
                'created_at' => $c->created_at?->toIso8601String(),
            ])->values()),
            'events' => $this->whenLoaded('events', fn () => $this->events->map(fn (TaskEvent $e) => [
                'id' => $e->id,
                'actor' => ['type' => $e->actor_type->value, 'name' => $this->actorName($e->actor_type, $e->actor_id)],
                'field' => $e->field,
                'from' => $e->from,
                'to' => $e->to,
                'created_at' => $e->created_at?->toIso8601String(),
            ])->values()),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }

    private function actorName(ActorType $type, ?string $id): ?string
    {
        return match ($type) {
            ActorType::User => $id ? User::query()->whereKey($id)->value('name') : null,
            ActorType::Agent => $id ? Agent::withTrashed()->whereKey($id)->value('name') : null,
            ActorType::System => 'Sistema',
        };
    }
}
