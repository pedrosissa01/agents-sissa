<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\CommandResource;
use App\Models\Project;
use App\Models\Workflow;
use App\Services\CommandService;
use App\Support\CurrentOrganization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class WorkflowController extends Controller
{
    public function __construct(private readonly CommandService $commands) {}

    public function index(CurrentOrganization $current): JsonResponse
    {
        return response()->json(['data' => Workflow::query()->where('organization_id', $current->id())->orderByDesc('is_system')->orderBy('name')->get()->map(fn (Workflow $w) => $this->present($w))]);
    }

    public function show(CurrentOrganization $current, string $workflow): JsonResponse
    {
        return response()->json(['data' => $this->present($this->find($current, $workflow))]);
    }

    public function store(Request $request, CurrentOrganization $current): JsonResponse
    {
        Gate::authorize('manage', $current->organization);
        $data = $this->validated($request);
        $this->validateSteps($data['steps']);
        $workflow = Workflow::query()->create([...$data, 'organization_id' => $current->id(), 'created_by' => $request->user()->getKey()]);

        return response()->json(['data' => $this->present($workflow)], 201);
    }

    public function update(Request $request, CurrentOrganization $current, string $workflow): JsonResponse
    {
        Gate::authorize('manage', $current->organization);
        $model = $this->find($current, $workflow);
        $data = $this->validated($request);
        $this->validateSteps($data['steps']);
        // Execuções existentes guardam a versão usada; editar gera nova versão.
        $model->update([...$data, 'version' => $model->version + 1]);

        return response()->json(['data' => $this->present($model)]);
    }

    public function destroy(CurrentOrganization $current, string $workflow): Response
    {
        Gate::authorize('manage', $current->organization);
        $this->find($current, $workflow)->delete();

        return response()->noContent();
    }

    public function run(Request $request, CurrentOrganization $current, string $workflow): CommandResource
    {
        $data = $request->validate([
            'project_id' => ['required', 'uuid', Rule::exists('projects', 'id')->where('organization_id', $current->id())->whereNull('deleted_at')],
            'note' => ['nullable', 'string', 'max:5000'],
        ]);
        $command = $this->commands->runWorkflow($this->find($current, $workflow), Project::query()->findOrFail($data['project_id']), $request->user(), $data['note'] ?? null);

        return (new CommandResource($command->load(['project', 'workflow', 'requester:id,name', 'steps.assignee', 'steps.project', 'steps.dependencies', 'updates'])))->detailed();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:5000'],
            'max_parallel' => ['sometimes', 'integer', 'between:1,5'],
            'steps' => ['required', 'array', 'min:1', 'max:20'],
            'steps.*.key' => ['required', 'string', 'max:60', 'regex:/^[a-z0-9-]+$/'],
            'steps.*.title' => ['required', 'string', 'max:200'],
            'steps.*.agent' => ['nullable', 'string', 'max:80'],
            'steps.*.instructions' => ['nullable', 'string', 'max:5000'],
            'steps.*.depends_on' => ['sometimes', 'array'],
            'steps.*.depends_on.*' => ['string', 'max:60'],
            'steps.*.requires_approval' => ['sometimes', 'boolean'],
            'steps.*.expected_output' => ['nullable', 'string', 'max:500'],
            'steps.*.timeout_minutes' => ['nullable', 'integer', 'between:5,10080'],
            'steps.*.max_attempts' => ['nullable', 'integer', 'between:1,5'],
        ], ['steps.*.key.regex' => 'Chaves de etapa: letras minúsculas, números e hífen.']);
    }

    /** @param array<int, array<string, mixed>> $steps */
    private function validateSteps(array $steps): void
    {
        // Mesmas regras de plano, sem a checagem de vínculo de agentes (feita ao executar, por projeto).
        $keys = array_column($steps, 'key');
        abort_if(count($keys) !== count(array_unique($keys)), 422, 'Chaves de etapa duplicadas.');
        foreach ($steps as $step) {
            foreach ($step['depends_on'] ?? [] as $dep) {
                abort_unless(in_array($dep, $keys, true), 422, "Dependência inexistente: {$dep}.");
            }
        }
        $graph = array_combine($keys, array_map(fn ($s) => $s['depends_on'] ?? [], $steps));
        $state = [];
        $visit = function (string $n) use (&$visit, &$state, $graph): void {
            abort_if(($state[$n] ?? 0) === 1, 422, 'O workflow contém dependências circulares.');
            if (($state[$n] ?? 0) === 2) {
                return;
            }
            $state[$n] = 1;
            foreach ($graph[$n] as $m) {
                $visit($m);
            }
            $state[$n] = 2;
        };
        foreach ($keys as $k) {
            $visit($k);
        }
    }

    private function find(CurrentOrganization $current, string $id): Workflow
    {
        return Workflow::query()->where('organization_id', $current->id())->findOrFail($id);
    }

    /** @return array<string, mixed> */
    private function present(Workflow $w): array
    {
        return [
            'id' => $w->id, 'name' => $w->name, 'description' => $w->description, 'steps' => $w->steps,
            'max_parallel' => $w->max_parallel, 'version' => $w->version, 'is_system' => $w->is_system,
            'updated_at' => $w->updated_at?->toIso8601String(),
        ];
    }
}
