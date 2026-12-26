<?php

namespace App\Http\Requests\Concerns;

use App\Support\CurrentOrganization;

trait AuthorizesOrganizationManagement
{
    public function authorize(): bool
    {
        return $this->user()->can('manage', app(CurrentOrganization::class)->organization);
    }
}
