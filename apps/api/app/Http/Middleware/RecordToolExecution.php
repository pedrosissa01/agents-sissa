<?php

namespace App\Http\Middleware;

use App\Models\ToolExecution;
use App\Support\McpContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Registra cada chamada à API MCP depois da resposta (status e duração reais).
 * Grava apenas metadados — nunca argumentos ou conteúdo.
 */
class RecordToolExecution
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->attributes->set('mcp_started_at', hrtime(true));

        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        $context = $request->attributes->get('mcp_context');
        // Somente requisições que passaram pela autenticação MCP são registradas.
        if (! $context instanceof McpContext || ! $request->route()) {
            return;
        }

        try {
            $uri = (string) $request->route()->uri();
            $tool = trim(preg_replace('#\{[^}]+\}#', '*', substr($uri, strlen('api/mcp/'))) ?? $uri, '/');
            $agent = $request->input('agent') ?? $request->query('agent') ?? $request->route('agent');

            ToolExecution::query()->create([
                'organization_id' => $context->organizationId,
                'token_id' => $context->token->getKey(),
                'user_id' => $context->userId,
                'tool' => mb_substr($tool, 0, 80),
                'method' => $request->method(),
                'agent_slug' => is_string($agent) ? mb_substr($agent, 0, 80) : null,
                'status' => $response->getStatusCode(),
                'duration_ms' => (int) ((hrtime(true) - (int) $request->attributes->get('mcp_started_at', hrtime(true))) / 1e6),
            ]);
        } catch (\Throwable $e) {
            Log::warning('tool_execution_log_failed', ['error' => $e->getMessage()]);
        }
    }
}
