<?php

namespace App\Support;

use App\Enums\OrganizationRole;
use App\Models\Organization;

/**
 * Organização ativa da requisição autenticada, resolvida e validada pelo
 * middleware ResolveCurrentOrganization. Toda consulta de domínio deve usar
 * este contexto — nunca um organization_id vindo do cliente.
 */
final readonly class CurrentOrganization
{
    public function __construct(
        public Organization $organization,
        public OrganizationRole $role,
    ) {}

    public function id(): string
    {
        return $this->organization->getKey();
    }
}
