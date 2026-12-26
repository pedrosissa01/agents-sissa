<?php

namespace App\Http\Middleware;

use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Support\CurrentOrganization;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveCurrentOrganization
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_if($user === null, 401);

        // Tokens pessoais restritos (MCP) não acessam a API comum.
        app(RejectScopedTokens::class)->handle($request, fn () => response()->noContent());

        $membership = OrganizationMember::query()
            ->where('user_id', $user->getKey())
            ->when($user->current_organization_id, fn ($q, $id) => $q->orderByRaw('organization_id = ? desc', [$id]))
            ->orderBy('created_at')
            ->first();

        abort_if($membership === null, 403, 'Usuário não pertence a nenhuma organização.');

        if ($user->current_organization_id !== $membership->organization_id) {
            $user->forceFill(['current_organization_id' => $membership->organization_id])->save();
        }

        $organization = Organization::query()->findOrFail($membership->organization_id);
        $user->setRelation('currentOrganization', $organization);

        app()->instance(CurrentOrganization::class, new CurrentOrganization($organization, $membership->role));

        return $next($request);
    }
}
