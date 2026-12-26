<?php

namespace App\Models;

use App\Enums\OrganizationRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property string $id
 * @property string $name
 * @property string $email
 * @property string|null $current_organization_id
 * @property Carbon|null $created_at
 */
#[Fillable(['name', 'email', 'password', 'current_organization_id'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasUuids, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function currentOrganization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'current_organization_id');
    }

    /** @return BelongsToMany<Organization, $this, OrganizationMember> */
    public function organizations(): BelongsToMany
    {
        return $this->belongsToMany(Organization::class, 'organization_members')
            ->using(OrganizationMember::class)
            ->withPivot(['id', 'role'])
            ->withTimestamps();
    }

    public function roleIn(Organization|string $organization): ?OrganizationRole
    {
        $organizationId = $organization instanceof Organization ? $organization->getKey() : $organization;

        $role = OrganizationMember::query()
            ->where('organization_id', $organizationId)
            ->where('user_id', $this->getKey())
            ->value('role');

        if ($role === null) {
            return null;
        }

        return $role instanceof OrganizationRole ? $role : OrganizationRole::from($role);
    }

    public function belongsToOrganization(Organization|string $organization): bool
    {
        return $this->roleIn($organization) !== null;
    }
}
