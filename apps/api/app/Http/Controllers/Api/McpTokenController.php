<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PersonalAccessToken;
use App\Services\ActivityLogger;
use App\Support\CurrentOrganization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Tokens de acesso para conectar o Claude Code ao servidor MCP.
 * O valor em texto puro é exibido uma única vez; no banco fica apenas o hash.
 */
class McpTokenController extends Controller
{
    public function __construct(private readonly ActivityLogger $activity) {}

    public function index(CurrentOrganization $current): JsonResponse
    {
        Gate::authorize('manage', $current->organization);

        $tokens = PersonalAccessToken::query()
            ->where('organization_id', $current->id())
            ->whereJsonContains('abilities', 'mcp')
            ->with('tokenable')
            ->latest()
            ->get();

        return response()->json(['data' => $tokens->map(fn (PersonalAccessToken $t) => $this->present($t))]);
    }

    public function store(Request $request, CurrentOrganization $current): JsonResponse
    {
        Gate::authorize('manage', $current->organization);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'agent_ids' => ['nullable', 'array', 'min:1', 'max:50'],
            'agent_ids.*' => ['uuid', 'distinct', Rule::exists('agents', 'id')->where('organization_id', $current->id())->whereNull('deleted_at')],
            'expires_in_days' => ['nullable', 'integer', 'between:1,365'],
        ]);

        $new = $request->user()->createToken(
            $data['name'],
            ['mcp'],
            isset($data['expires_in_days']) ? now()->addDays($data['expires_in_days']) : null,
        );

        /** @var PersonalAccessToken $token */
        $token = $new->accessToken;
        $token->forceFill(['organization_id' => $current->id(), 'agent_ids' => $data['agent_ids'] ?? null])->save();

        $this->activity->byUser($request->user(), 'mcp_token.created', null, ['name' => $data['name']], $current->id());

        return response()->json(['data' => [...$this->present($token->load('tokenable')), 'plain_text_token' => $new->plainTextToken]], 201);
    }

    public function destroy(Request $request, CurrentOrganization $current, int $token): Response
    {
        Gate::authorize('manage', $current->organization);

        $model = PersonalAccessToken::query()->where('organization_id', $current->id())->findOrFail($token);
        $model->delete();
        $this->activity->byUser($request->user(), 'mcp_token.revoked', null, ['name' => $model->name], $current->id());

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private function present(PersonalAccessToken $t): array
    {
        return [
            'id' => $t->id,
            'name' => $t->name,
            'agent_ids' => $t->agent_ids,
            'owner' => $t->tokenable?->getAttribute('name'),
            'last_used_at' => $t->last_used_at?->toIso8601String(),
            'expires_at' => $t->expires_at?->toIso8601String(),
            'created_at' => $t->created_at?->toIso8601String(),
        ];
    }
}
