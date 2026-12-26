<?php

namespace App\Actions;

use App\Enums\OrganizationRole;
use App\Models\Organization;
use App\Models\User;
use App\Services\ActivityLogger;
use Database\Seeders\AgentSeeder;
use Database\Seeders\ProjectSeeder;
use Database\Seeders\WorkflowSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Cria (ou reutiliza) a organização e o usuário proprietário. Idempotente por e-mail/slug.
 */
class CreateOwner
{
    public function __construct(private readonly ActivityLogger $activity) {}

    public function handle(string $name, string $email, string $password, string $organizationName = 'Sissa Studio'): User
    {
        return DB::transaction(function () use ($name, $email, $password, $organizationName) {
            $organization = Organization::query()->firstOrCreate(
                ['slug' => Str::slug($organizationName)],
                ['name' => $organizationName],
            );

            $user = User::query()->firstOrNew(['email' => strtolower($email)]);
            $user->fill(['name' => $name, 'password' => $password]);
            $user->current_organization_id ??= $organization->getKey();
            $user->save();

            // Equipe oficial disponível desde o primeiro acesso (idempotente).
            (new AgentSeeder)->seedFor($organization);
            (new ProjectSeeder)->seedFor($organization);
            (new WorkflowSeeder)->seedFor($organization);

            if (! $user->belongsToOrganization($organization)) {
                $organization->members()->attach($user->getKey(), ['role' => OrganizationRole::Owner->value]);
                $this->activity->byUser($user, 'organization.created', $organization, organizationId: $organization->getKey());
            }

            return $user;
        });
    }
}
