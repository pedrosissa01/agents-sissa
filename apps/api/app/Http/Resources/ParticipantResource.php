<?php

namespace App\Http\Resources;

use App\Enums\ParticipantType;
use App\Models\ConversationParticipant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ConversationParticipant */
class ParticipantResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $isAgent = $this->participant_type === ParticipantType::Agent;

        return [
            'type' => $this->participant_type->value,
            'id' => $this->participant_id,
            'name' => $isAgent ? $this->agent?->name : $this->user?->name,
            'avatar_url' => $isAgent ? $this->agent?->avatar_path : null,
            'role_title' => $isAgent ? $this->agent?->role_title : null,
            'slug' => $isAgent ? $this->agent?->slug : null,
            'status' => $isAgent ? $this->agent?->status->value : null,
            'role' => $this->role,
        ];
    }
}
