<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\AuthorizesOrganizationManagement;
use App\Support\CurrentOrganization;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveProjectRequest extends FormRequest
{
    use AuthorizesOrganizationManagement;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $req = $this->isMethod('post') ? 'required' : 'sometimes';

        return [
            'name' => [$req, 'string', 'min:2', 'max:120'],
            'description' => ['nullable', 'string', 'max:5000'],
            'status' => ['sometimes', Rule::in(['active', 'paused', 'archived'])],
            'color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'stack' => ['sometimes', 'array', 'max:40'],
            'stack.*' => ['string', 'max:60'],
            'repositories' => ['sometimes', 'array', 'max:20'],
            'repositories.*.url' => ['required', 'string', 'max:500', 'regex:/^(https:\/\/|git@)[^\s]+$/'],
            'repositories.*.branch' => ['nullable', 'string', 'max:120'],
            'instructions' => ['nullable', 'string', 'max:100000'],
            'agent_ids' => ['sometimes', 'array', 'max:50'],
            'agent_ids.*' => ['uuid', 'distinct', Rule::exists('agents', 'id')
                ->where('organization_id', app(CurrentOrganization::class)->id())
                ->whereNull('deleted_at')],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['repositories.*.url.regex' => 'Use uma URL https:// ou git@.'];
    }
}
