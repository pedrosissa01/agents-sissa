<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menor privilégio: tokens pessoais (ex.: MCP) só acessam as rotas /api/mcp.
 * Rotas comuns (inclusive /api/broadcasting/auth) exigem a sessão do navegador
 * ou um token com ability "api".
 */
class RejectScopedTokens
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->user()?->currentAccessToken();

        if ($token instanceof PersonalAccessToken && ! $token->can('api')) {
            abort(403, 'Token sem acesso a esta rota.');
        }

        return $next($request);
    }
}
