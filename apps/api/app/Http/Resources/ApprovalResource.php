<?php

namespace App\Http\Resources;

use App\Models\Approval;
use App\Services\ApprovalService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Approval */
class ApprovalResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'action' => $this->action->value,
            'action_label' => $this->action->label(),
            'title' => $this->title,
            'justification' => $this->justification,
            'affected_resources' => $this->affected_resources,
            'risks' => $this->risks,
            'payload' => (object) $this->payload,
            'status' => $this->effectiveStatus()->value,
            'requested_by' => [
                'type' => $this->requested_by_type->value,
                'name' => app(ApprovalService::class)->requesterName($this->resource),
                'avatar_url' => $this->requested_by_type->value === 'agent' ? $this->requesterAgent?->avatar_path : null,
            ],
            'project' => $this->project ? ['id' => $this->project->id, 'name' => $this->project->name, 'slug' => $this->project->slug] : null,
            'task' => $this->task ? ['id' => $this->task->id, 'identifier' => $this->task->identifier(), 'title' => $this->task->title] : null,
            'expires_at' => $this->expires_at->toIso8601String(),
            'resolved_by' => $this->resolver?->name,
            'resolved_at' => $this->resolved_at?->toIso8601String(),
            'resolution_note' => $this->resolution_note,
            'consumed_at' => $this->consumed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
