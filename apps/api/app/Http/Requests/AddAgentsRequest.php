<?php

namespace App\Http\Requests;

use App\Support\CurrentOrganization;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AddAgentsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage', $this->route('conversation'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'agent_ids' => ['required', 'array', 'min:1', 'max:20'],
            'agent_ids.*' => ['uuid', 'distinct', Rule::exists('agents', 'id')
                ->where('organization_id', app(CurrentOrganization::class)->id())
                ->whereNull('deleted_at')],
        ];
    }
}
