<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreateOwnerCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_owner_and_organization_idempotently(): void
    {
        foreach ([1, 2] as $_) {
            $this->artisan('sissa:create-owner', ['--name' => 'Dono', '--email' => 'Owner@Sissa.test'])
                ->expectsQuestion('Senha (mín. 12 caracteres, maiúsculas, minúsculas e números)', 'SenhaForte12345')
                ->assertSuccessful();
        }

        $user = User::query()->where('email', 'owner@sissa.test')->sole();
        $this->assertSame('owner', $user->roleIn($user->current_organization_id)?->value);
        $this->assertDatabaseCount('organization_members', 1);
    }

    public function test_rejects_weak_password(): void
    {
        $this->artisan('sissa:create-owner', ['--name' => 'X', '--email' => 'x@sissa.test'])
            ->expectsQuestion('Senha (mín. 12 caracteres, maiúsculas, minúsculas e números)', 'fraca')
            ->assertFailed();
        $this->assertDatabaseCount('users', 0);
    }
}
