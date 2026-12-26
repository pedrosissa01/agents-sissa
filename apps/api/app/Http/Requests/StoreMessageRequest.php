<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('send', $this->route('conversation'));
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['body' => trim((string) $this->input('body'))]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'max:10000'],
            // A mensagem respondida precisa pertencer à mesma conversa.
            'reply_to_id' => ['nullable', 'uuid', Rule::exists('messages', 'id')
                ->where('conversation_id', $this->route('conversation')->getKey())],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['body.required' => 'A mensagem está vazia.', 'body.max' => 'Mensagem muito longa (máx. 10.000 caracteres).'];
    }
}
