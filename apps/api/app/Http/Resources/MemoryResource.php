<?php

namespace App\Http\Resources;

use App\Enums\ActorType;
use App\Models\Agent;
use App\Models\Memory;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Memory */
class MemoryResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'scope' => $this->scope,
            'category' => $this->category,
            'tags' => $this->tags,
            'content' => $this->content,
            'importance' => $this->importance,
            'agent' => $this->agent ? ['id' => $this->agent->id, 'slug' => $this->agent->slug, 'name' => $this->agent->name, 'avatar_url' => $this->agent->avatar_path] : null,
            'project' => $this->project ? ['id' => $this->project->id, 'slug' => $this->project->slug, 'name' => $this->project->name] : null,
            'task' => $this->task ? ['id' => $this->task->id, 'title' => $this->task->title] : null,
            'conversation_id' => $this->conversation_id,
            'created_by' => [
                'type' => $this->created_by_type->value,
                'name' => match ($this->created_by_type) {
                    ActorType::Agent => Agent::withTrashed()->whereKey($this->created_by_id)->value('name'),
                    ActorType::User => User::query()->whereKey($this->created_by_id)->value('name'),
                    ActorType::System => 'Sistema',
                },
            ],
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
