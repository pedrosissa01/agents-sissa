<?php

namespace App\Models;

use App\Enums\OrganizationRole;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * @property string $id
 * @property string $organization_id
 * @property string $user_id
 * @property OrganizationRole $role
 */
class OrganizationMember extends Pivot
{
    use HasUuids;

    protected $table = 'organization_members';

    public $incrementing = false;

    protected $keyType = 'string';

    protected function casts(): array
    {
        return ['role' => OrganizationRole::class];
    }
}
