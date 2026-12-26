<?php

namespace App\Http\Requests;

use App\Support\CurrentOrganization;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreGroupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:1', 'max:120'],
            'agent_ids' => ['required', 'array', 'min:1', 'max:20'],
            // Só agentes da organização atual (impede referência a agentes de outros tenants).
            'agent_ids.*' => ['uuid', 'distinct', Rule::exists('agents', 'id')
                ->where('organization_id', app(CurrentOrganization::class)->id())
                ->whereNull('deleted_at')],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'title.required' => 'Dê um nome ao grupo.',
            'agent_ids.required' => 'Adicione pelo menos um agente.',
            'agent_ids.min' => 'Adicione pelo menos um agente.',
            'agent_ids.*.exists' => 'Agente inválido.',
        ];
    }
}
