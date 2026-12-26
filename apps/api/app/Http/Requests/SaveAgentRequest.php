<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\AuthorizesOrganizationManagement;
use Illuminate\Foundation\Http\FormRequest;

/** Criação (POST) exige prompt; edição (PATCH) aceita campos parciais. */
class SaveAgentRequest extends FormRequest
{
    use AuthorizesOrganizationManagement;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $creating = $this->isMethod('post');
        $req = $creating ? 'required' : 'sometimes';

        return [
            'name' => [$req, 'string', 'min:2', 'max:80'],
            'role_title' => [$req, 'string', 'max:120'],
            'description' => [$req, 'string', 'max:2000'],
            'personality' => ['nullable', 'string', 'max:2000'],
            'specialties' => ['sometimes', 'array', 'max:30'],
            'specialties.*' => ['string', 'max:60'],
            'autonomy_level' => ['sometimes', 'integer', 'between:0,3'],
            'preferred_model' => ['nullable', 'string', 'max:80'],
            'system_prompt' => [$creating ? 'required' : 'prohibited', 'string', 'max:50000'],
            'instructions' => [$creating ? 'nullable' : 'prohibited', 'string', 'max:50000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'system_prompt.prohibited' => 'Para alterar o prompt, publique uma nova versão.',
            'name.required' => 'Informe o nome do agente.',
        ];
    }
}
