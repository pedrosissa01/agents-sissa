<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\AuthorizesOrganizationManagement;
use Illuminate\Foundation\Http\FormRequest;

class PublishAgentVersionRequest extends FormRequest
{
    use AuthorizesOrganizationManagement;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'system_prompt' => ['required', 'string', 'max:50000'],
            'instructions' => ['nullable', 'string', 'max:50000'],
        ];
    }
}
