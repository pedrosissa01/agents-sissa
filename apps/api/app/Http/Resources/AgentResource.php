<?php

namespace App\Http\Resources;

use App\Models\Agent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Agent */
class AgentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name' => $this->name,
            'role_title' => $this->role_title,
            'avatar_url' => $this->avatar_path,
            'description' => $this->description,
            'personality' => $this->personality,
            'specialties' => $this->specialties,
            'status' => $this->status->value,
            'provider' => $this->provider,
            'preferred_model' => $this->preferred_model,
            'autonomy_level' => $this->autonomy_level,
            'is_system' => $this->is_system,
            'last_activity_at' => $this->last_activity_at?->toIso8601String(),
            'projects' => $this->whenLoaded('projects', fn () => $this->projects->map(fn ($p) => ['id' => $p->id, 'slug' => $p->slug, 'name' => $p->name, 'color' => $p->color])->values()),
            'current_version' => $this->whenLoaded('currentVersion', fn () => $this->currentVersion ? [
                'version' => $this->currentVersion->version,
                'system_prompt' => $this->currentVersion->system_prompt,
                'instructions' => $this->currentVersion->instructions,
                'created_at' => $this->currentVersion->created_at?->toIso8601String(),
            ] : null),
        ];
    }
}
