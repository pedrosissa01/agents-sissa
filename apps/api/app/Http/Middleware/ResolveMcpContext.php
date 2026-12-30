<?php

namespace App\Http\Middleware;

use App\Enums\OrganizationRole;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\PersonalAccessToken;
use App\Services\KillSwitch;
use App\Support\CurrentOrganization;
use App\Support\McpContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rotas /api/mcp: exige token pessoal com ability "mcp", vinculado a uma
 * organização da qual o dono ainda é membro. Com o kill switch ativo,
 * somente leituras são permitidas.
 */
class ResolveMcpContext
{
    public function __construct(private readonly KillSwitch $killSwitch) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $token = $user?->currentAccessToken();

        abort_unless($token instanceof PersonalAccessToken && $token->can('mcp') && $token->organization_id, 403, 'Token MCP inválido.');

        $role = OrganizationMember::query()
            ->where('organization_id', $token->organization_id)
            ->where('user_id', $user->getKey())
            ->value('role');
        abort_if($role === null, 403, 'O dono do token não pertence mais à organização.');

        $role = $role instanceof OrganizationRole ? $role : OrganizationRole::from($role);
        // Tokens MCP são emitidos por owner/admin; se o dono perdeu o papel, o token deixa de valer.
        abort_unless($role->canManageOrganization(), 403, 'O dono do token não tem mais permissão para usar o MCP.');

        // Presença real: registrada somente após as validações acima.
        $client = (string) $request->header('X-Sissa-Client');
        $token->forceFill([
            'mcp_seen_at' => now(),
            'mcp_client' => str_starts_with($client, 'local-ai:') ? mb_substr($client, 0, 120) : null,
        ])->saveQuietly();

        $organization = Organization::query()->findOrFail($token->organization_id);
        app()->instance(CurrentOrganization::class, new CurrentOrganization($organization, $role));
        $context = new McpContext($token, $organization->getKey(), (string) $user->getKey());
        app()->instance(McpContext::class, $context);
        $request->attributes->set('mcp_context', $context);

        if (! $request->isMethodSafe() && $this->killSwitch->isActive($organization->getKey())) {
            abort(423, 'Kill switch ativo: novas ações de agentes estão bloqueadas.');
        }

        return $next($request);
    }
}
