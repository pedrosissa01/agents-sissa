<?php

namespace App\Policies;

use App\Models\Organization;
use App\Models\User;

class OrganizationPolicy
{
    public function view(User $user, Organization $organization): bool
    {
        return $user->belongsToOrganization($organization);
    }

    /** Somente proprietários e administradores podem acionar o kill switch. */
    public function manageKillSwitch(User $user, Organization $organization): bool
    {
        return (bool) $user->roleIn($organization)?->canManageOrganization();
    }

    /** Criar/editar agentes, projetos e integrações. */
    public function manage(User $user, Organization $organization): bool
    {
        return (bool) $user->roleIn($organization)?->canManageOrganization();
    }
}
