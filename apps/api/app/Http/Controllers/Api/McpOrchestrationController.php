<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Command;
use App\Models\Task;
use App\Models\Workflow;
use App\Services\CommandService;
use App\Support\Actor;
use App\Support\McpContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * MCP — orquestração. Planejar exige agente com autonomia 3 (pode delegar, ex.: Atlas).
 * Comandos visíveis: apenas os solicitados pelo dono do token.
 */
class McpOrchestrationController extends Controller
{
    public function __construct(private readonly CommandService $commands) {}

    private function mcp(): McpContext
    {
        return app(McpContext::class);
    }

    public function pending(): JsonResponse
    {
        $items = Command::query()->where('organization_id', $this->mcp()->organizationId)
            ->where('requested_by', $this->mcp()->userId)
            ->whereIn('status', ['awaiting_plan', 'awaiting_report', 'failed'])
            ->whereNull('report')
            ->with('project')->oldest()->limit(10)->get();

        return response()->json(['data' => $items->map(fn (Command $c) => [
            'id' => $c->id, 'title' => $c->title, 'status' => $c->status,
            'needs' => $c->status === 'awaiting_plan' ? 'create_plan' : 'complete_command',
            'project' => $c->project->slug, 'created_at' => $c->created_at?->toIso8601String(),
        ])]);
    }

    public function show(string $command): JsonResponse
    {
        $model = $this->find($command)->load(['project.agents', 'steps.assignee', 'steps.dependencies', 'steps.project', 'updates.authorAgent', 'updates.authorUser:id,name']);

        return response()->json(['data' => [
            'id' => $model->id,
            'title' => $model->title,
            'request' => $model->request,
            'status' => $model->status,
            'max_parallel' => $model->max_parallel,
            'project' => [
                'slug' => $model->project->slug,
                'name' => $model->project->name,
                'linked_agents' => $model->project->agents->map(fn ($a) => ['slug' => $a->slug, 'name' => $a->name, 'role_title' => $a->role_title, 'specialties' => $a->specialties])->values(),
            ],
            'plan_summary' => $model->plan_summary,
            'steps' => $model->steps->map(fn (Task $t) => [
                'key' => $t->step_key, 'identifier' => $t->identifier(), 'title' => $t->title, 'kind' => $t->kind,
                'agent' => $t->assignee?->slug, 'status' => $t->status->value, 'depends_on' => $t->dependencies->pluck('step_key')->filter()->values(),
                'result' => $t->result, 'attempts' => "{$t->attempts}/{$t->max_attempts}",
            ])->values(),
            'updates' => $model->updates->map(fn ($u) => ['from' => $u->authorAgent->name ?? $u->authorUser->name ?? 'Sistema', 'body' => $u->body])->values(),
            'limits' => ['max_steps' => Command::MAX_STEPS, 'max_parallel' => $model->max_parallel],
        ]]);
    }

    public function plan(Request $request, string $command): JsonResponse
    {
        $data = $request->validate([
            'agent' => ['required', 'string', 'max:80'],
            'summary' => ['nullable', 'string', 'max:5000'],
            'steps' => ['required', 'array', 'min:1', 'max:'.Command::MAX_STEPS],
            'steps.*.key' => ['required', 'string', 'max:60', 'regex:/^[a-z0-9-]+$/'],
            'steps.*.title' => ['required', 'string', 'max:200'],
            'steps.*.agent' => ['nullable', 'string', 'max:80'],
            'steps.*.instructions' => ['nullable', 'string', 'max:5000'],
            'steps.*.depends_on' => ['sometimes', 'array'],
            'steps.*.depends_on.*' => ['string', 'max:60'],
            'steps.*.requires_approval' => ['sometimes', 'boolean'],
            'steps.*.expected_output' => ['nullable', 'string', 'max:500'],
            'steps.*.acceptance_criteria' => ['sometimes', 'array', 'max:10'],
            'steps.*.acceptance_criteria.*' => ['string', 'max:500'],
            'steps.*.timeout_minutes' => ['nullable', 'integer', 'between:5,10080'],
            'steps.*.max_attempts' => ['nullable', 'integer', 'between:1,5'],
        ]);
        $planner = $this->mcp()->agent($data['agent']);
        abort_if($planner->autonomy_level < 3, 403, "{$planner->name} não tem autonomia para planejar e delegar (requer nível 3).");

        $model = $this->find($command);
        $this->commands->applyPlan($model, $data['steps'], Actor::agent($planner), $data['summary'] ?? null);

        return $this->show($command);
    }

    public function progress(Request $request, string $command): JsonResponse
    {
        $data = $request->validate(['agent' => ['required', 'string', 'max:80'], 'body' => ['required', 'string', 'max:5000']]);
        $agent = $this->mcp()->agent($data['agent']);
        $this->commands->addUpdate($this->find($command), Actor::agent($agent), $data['body']);

        return response()->json(['data' => ['ok' => true]], 201);
    }

    public function complete(Request $request, string $command): JsonResponse
    {
        $data = $request->validate(['agent' => ['required', 'string', 'max:80'], 'report' => ['required', 'string', 'max:50000']]);
        $agent = $this->mcp()->agent($data['agent']);
        abort_if($agent->autonomy_level < 3, 403, "{$agent->name} não pode consolidar comandos (requer nível 3).");
        $this->commands->complete($this->find($command), $data['report'], Actor::agent($agent));

        return $this->show($command);
    }

    public function workflow(string $workflow): JsonResponse
    {
        $model = Workflow::query()->where('organization_id', $this->mcp()->organizationId)
            ->where(Str::isUuid($workflow) ? 'id' : 'name', $workflow)
            ->firstOr(fn () => abort(404, 'Workflow não encontrado.'));

        return response()->json(['data' => ['id' => $model->id, 'name' => $model->name, 'description' => $model->description, 'version' => $model->version, 'steps' => $model->steps]]);
    }

    private function find(string $id): Command
    {
        return Command::query()->where('organization_id', $this->mcp()->organizationId)
            ->where('requested_by', $this->mcp()->userId)
            ->findOr($id, fn () => abort(404, 'Comando não encontrado.'));
    }
}
