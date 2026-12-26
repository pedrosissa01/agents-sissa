<?php

namespace App\Http\Resources;

use App\Enums\ActorType;
use App\Models\Artifact;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Artifact */
class ArtifactResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'mime_type' => $this->mime_type,
            'size' => $this->size,
            'created_by' => [
                'type' => $this->created_by_type->value,
                'name' => $this->created_by_type === ActorType::Agent ? $this->creatorAgent?->name : $this->creatorUser?->name,
            ],
            'task_id' => $this->task_id,
            'conversation_id' => $this->conversation_id,
            'download_url' => "/api/artifacts/{$this->id}/download",
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
