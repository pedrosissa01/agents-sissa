<?php

namespace App\Http\Requests;

use App\Support\CurrentOrganization;
use Illuminate\Foundation\Http\FormRequest;

class UpdateKillSwitchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manageKillSwitch', app(CurrentOrganization::class)->organization);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'active' => ['required', 'boolean'],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
