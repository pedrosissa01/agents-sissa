<?php

namespace App\Enums;

enum OrganizationRole: string
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Member = 'member';

    public function canManageOrganization(): bool
    {
        return $this === self::Owner || $this === self::Admin;
    }
}
