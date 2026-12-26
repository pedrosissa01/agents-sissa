<?php

namespace App\Http\Resources;

use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Project */
class ProjectResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'key' => $this->key,
            'name' => $this->name,
            'description' => $this->description,
            'status' => $this->status->value,
            'color' => $this->color,
            'stack' => $this->stack,
            'repositories' => $this->repositories,
            'instructions' => $this->instructions,
            'agents' => $this->whenLoaded('agents', fn () => $this->agents->map(fn ($a) => [
                'id' => $a->id, 'slug' => $a->slug, 'name' => $a->name, 'role_title' => $a->role_title, 'avatar_url' => $a->avatar_path,
            ])->values()),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
