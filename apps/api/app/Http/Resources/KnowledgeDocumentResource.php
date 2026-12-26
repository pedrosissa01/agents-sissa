<?php

namespace App\Http\Resources;

use App\Enums\ActorType;
use App\Models\Agent;
use App\Models\KnowledgeDocument;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

/** @mixin KnowledgeDocument */
class KnowledgeDocumentResource extends JsonResource
{
    public bool $withContent = true;

    public function summary(): static
    {
        $this->withContent = false;

        return $this;
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $name = fn (?ActorType $t, ?string $id) => match ($t) {
            ActorType::Agent => Agent::withTrashed()->whereKey($id)->value('name'),
            ActorType::User => User::query()->whereKey($id)->value('name'),
            default => 'Sistema',
        };

        return [
            'id' => $this->id,
            'title' => $this->title,
            'folder' => $this->folder,
            'kind' => $this->kind,
            'tags' => $this->tags,
            'project' => $this->project ? ['id' => $this->project->id, 'slug' => $this->project->slug, 'name' => $this->project->name, 'color' => $this->project->color] : null,
            'version' => $this->version,
            'excerpt' => Str::limit(preg_replace('/\s+/', ' ', strip_tags($this->content)) ?? '', 180),
            'content' => $this->when($this->withContent, $this->content),
            'artifact_url' => $this->artifact_id ? "/api/artifacts/{$this->artifact_id}/download" : null,
            'created_by' => $name($this->created_by_type, $this->created_by_id),
            'updated_by' => $name($this->updated_by_type, $this->updated_by_id),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
