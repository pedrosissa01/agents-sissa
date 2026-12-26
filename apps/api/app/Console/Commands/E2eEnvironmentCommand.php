<?php

namespace App\Console\Commands;

use App\Actions\CreateOwner;
use App\Models\Agent;
use App\Models\Organization;
use App\Models\PersonalAccessToken;
use App\Models\Project;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Ambiente isolado para os testes E2E (organização própria — nunca notifica
 * usuários reais). Proibido em produção.
 */
#[Signature('sissa:e2e {--teardown : remove a organização e o usuário de teste}')]
#[Description('Prepara (ou remove) a organização isolada usada pelos testes E2E.')]
class E2eEnvironmentCommand extends Command
{
    private const EMAIL = 'verify@sissa.local';

    private const ORG = 'E2E Verificação';

    public function handle(CreateOwner $createOwner): int
    {
        if (app()->isProduction()) {
            $this->components->error('Indisponível em produção.');

            return self::FAILURE;
        }

        Organization::query()->where('slug', Str::slug(self::ORG))->first()?->delete();
        User::query()->where('email', self::EMAIL)->first()?->delete();

        if ($this->option('teardown')) {
            $this->components->info('Ambiente E2E removido.');

            return self::SUCCESS;
        }

        $password = 'E2e'.Str::random(16).'9a';
        $user = $createOwner->handle('Verificação', self::EMAIL, $password, self::ORG);
        $org = Organization::query()->where('slug', Str::slug(self::ORG))->sole();

        $project = Project::query()->create(['organization_id' => $org->id, 'slug' => 'e2e-verificacao', 'name' => 'E2E Verificação', 'key' => 'EV', 'color' => '#7F786F']);
        $project->agents()->attach(Agent::query()->where('organization_id', $org->id)->whereIn('slug', ['atlas', 'back', 'front'])->pluck('id'));

        $new = $user->createToken('e2e-mcp', ['mcp']);
        /** @var PersonalAccessToken $token */
        $token = $new->accessToken;
        $token->forceFill(['organization_id' => $org->id])->save();

        $this->line('E2E_EMAIL='.self::EMAIL);
        $this->line("E2E_PASSWORD={$password}");
        $this->line("E2E_MCP_TOKEN={$new->plainTextToken}");
        $this->line('E2E_PROJECT_SLUG=e2e-verificacao');

        return self::SUCCESS;
    }
}
