<?php

namespace App\Http\Controllers\Api;

use App\Enums\ApprovalAction;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Events\TaskChanged;
use App\Http\Controllers\Controller;
use App\Http\Resources\ApprovalResource;
use App\Http\Resources\ArtifactResource;
use App\Models\Agent;
use App\Models\Approval;
use App\Models\Artifact;
use App\Models\Command;
use App\Models\Conversation;
use App\Models\Project;
use App\Models\Task;
use App\Services\ApprovalService;
use App\Services\ArtifactService;
use App\Services\TaskService;
use App\Support\Actor;
use App\Support\McpContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * MCP — tarefas, aprovações e artefatos. O agente informado em "agent" é um
 * seletor validado contra o escopo do token e contra o vínculo com o projeto.
 */
class McpWorkController extends Controller
{
    public function __construct(
        private readonly TaskService $tasks,
        private readonly ApprovalService $approvals,
        private readonly ArtifactService $artifacts,
    ) {}

    private function mcp(): McpContext
    {
        return app(McpContext::class);
    }

    // ------------------------- Tarefas -------------------------

    public function listTasks(Request $request): JsonResponse
    {
        $data = $request->validate([
            'project' => ['nullable', 'string', 'max:60'],
            'agent' => ['nullable', 'string', 'max:80'],
            'status' => ['nullable', 'array'],
            'status.*' => [Rule::enum(TaskStatus::class)],
            'limit' => ['nullable', 'integer', 'between:1,100'],
        ]);

        $query = Task::query()->with(['project', 'assignee'])
            ->whereIn('project_id', $this->scopedProjectIds())
            ->when($data['project'] ?? null, fn (Builder $q, $p) => $q->whereHas('project', fn (Builder $w) => $w->where('slug', $p)))
            ->when($data['status'] ?? null, fn (Builder $q, $s) => $q->whereIn('status', $s), fn (Builder $q) => $q->whereNotIn('status', ['done', 'cancelled']))
            ->orderByRaw("case priority when 'urgent' then 0 when 'high' then 1 when 'medium' then 2 else 3 end")
            ->orderBy('created_at');

        if (! empty($data['agent'])) {
            $query->where('assignee_agent_id', $this->mcp()->agent($data['agent'])->getKey());
        }

        return response()->json(['data' => $query->limit($data['limit'] ?? 30)->get()->map(fn (Task $t) => $this->presentTask($t, false))]);
    }

    public function getTask(string $task): JsonResponse
    {
        $model = $this->findTask($task)->load(['project', 'assignee', 'collaborators', 'parent.project', 'subtasks.project', 'dependencies.project', 'comments.authorAgent', 'comments.authorUser:id,name']);

        return response()->json(['data' => $this->presentTask($model, true)]);
    }

    public function createTask(Request $request): JsonResponse
    {
        $data = $request->validate([
            'agent' => ['required', 'string', 'max:80'],
            'project' => ['required', 'string', 'max:60'],
            'title' => ['required', 'string', 'min:1', 'max:200'],
            'description' => ['nullable', 'string', 'max:50000'],
            'priority' => ['nullable', Rule::enum(TaskPriority::class)],
            'assignee' => ['nullable', 'string', 'max:80'],
            'parent' => ['nullable', 'string', 'max:40'],
            'acceptance_criteria' => ['nullable', 'array', 'max:20'],
            'acceptance_criteria.*' => ['string', 'max:500'],
        ]);

        $agent = $this->mcp()->agent($data['agent']);
        $project = $this->projectFor($agent, $data['project']);

        $recent = Task::query()->where('organization_id', $this->mcp()->organizationId)
            ->where('created_by_type', 'agent')->where('created_at', '>', now()->subHour())->count();
        // Prevenção de loops: limite por organização (config sissa.max_agent_tasks_per_hour).
        abort_if($recent >= (int) config('sissa.max_agent_tasks_per_hour'), 429, 'Limite de tarefas criadas por agentes na última hora atingido.');

        $assignee = ! empty($data['assignee']) ? $this->mcp()->agent($data['assignee']) : null;
        $parent = ! empty($data['parent']) ? $this->findTask($data['parent']) : null;

        $task = $this->tasks->create($project, [
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'priority' => $data['priority'] ?? 'medium',
            'status' => TaskStatus::Pending,
            'assignee_agent_id' => $assignee?->getKey(),
            'parent_id' => $parent?->getKey(),
            'acceptance_criteria' => array_map(fn ($t) => ['text' => $t, 'done' => false], $data['acceptance_criteria'] ?? []),
        ], Actor::agent($agent));

        return response()->json(['data' => $this->presentTask($task->load(['project', 'assignee']), false)], 201);
    }

    public function claimTask(Request $request, string $task): JsonResponse
    {
        $data = $request->validate(['agent' => ['required', 'string', 'max:80']]);
        $model = $this->findTask($task);
        $agent = $this->actingAgent($model, $data['agent']);

        abort_if($model->kind === 'checkpoint', 409, 'Etapa de aprovação humana: não pode ser assumida por agentes.');
        abort_if($model->assignee_agent_id && $model->assignee_agent_id !== $agent->getKey(), 409, 'Tarefa já atribuída a outro agente.');
        abort_unless($model->status->agentCanClaim(), 409, "Não é possível assumir uma tarefa em \"{$model->status->value}\".");

        $updated = DB::transaction(function () use ($model, $agent) {
            if ($model->command_id) {
                // Trava o comando: reivindicações simultâneas não ultrapassam o paralelismo.
                $command = Command::query()->lockForUpdate()->findOrFail($model->command_id);
                $running = Task::query()->where('command_id', $command->getKey())->where('status', TaskStatus::Running->value)->count();
                abort_if($running >= $command->max_parallel, 409, "Limite de {$command->max_parallel} etapas em paralelo atingido neste comando.");
            }

            // Tentativa contada na mesma transação da mudança de status (recusas não consomem tentativas).
            return $this->tasks->update($model, ['assignee_agent_id' => $agent->getKey(), 'status' => TaskStatus::Running, 'attempts' => $model->attempts + 1], Actor::agent($agent));
        });

        return response()->json(['data' => $this->presentTask($updated->load(['project', 'assignee']), false)]);
    }

    public function updateTaskStatus(Request $request, string $task): JsonResponse
    {
        $data = $request->validate([
            'agent' => ['required', 'string', 'max:80'],
            'status' => ['required', Rule::in(TaskStatus::agentSettable())],
            'note' => ['nullable', 'string', 'max:5000'],
        ]);
        $model = $this->findTask($task);
        $agent = $this->workingAgent($model, $data['agent']);
        $this->assertAgentCanChange($model);

        $updated = $this->tasks->update($model, ['status' => $data['status']], Actor::agent($agent));
        if (! empty($data['note'])) {
            $this->tasks->comment($updated, Actor::agent($agent), $data['note'], 'progress');
        }

        return response()->json(['data' => $this->presentTask($updated->load(['project', 'assignee']), false)]);
    }

    public function commentTask(Request $request, string $task): JsonResponse
    {
        $data = $request->validate([
            'agent' => ['required', 'string', 'max:80'],
            'body' => ['required', 'string', 'max:20000'],
            'progress' => ['nullable', 'integer', 'between:0,100'],
        ]);
        $model = $this->findTask($task);
        $agent = $this->actingAgent($model, $data['agent']);

        if (isset($data['progress'])) {
            $this->workingAgent($model, $data['agent']);
            $model = $this->tasks->update($model, ['progress' => $data['progress']], Actor::agent($agent));
        }
        $this->tasks->comment($model, Actor::agent($agent), $data['body'], isset($data['progress']) ? 'progress' : 'comment');

        return response()->json(['data' => ['ok' => true, 'progress' => $model->progress]], 201);
    }

    /** Entrega: vai para revisão humana (o "done" é sempre decisão do usuário). */
    public function completeTask(Request $request, string $task): JsonResponse
    {
        $data = $request->validate(['agent' => ['required', 'string', 'max:80'], 'result' => ['required', 'string', 'max:50000']]);
        $model = $this->findTask($task);
        $agent = $this->workingAgent($model, $data['agent']);
        $this->assertAgentCanChange($model);

        $updated = $this->tasks->update($model, ['status' => TaskStatus::InReview, 'result' => $data['result'], 'progress' => 100], Actor::agent($agent));
        $this->tasks->comment($updated, Actor::agent($agent), $data['result'], 'result');

        return response()->json(['data' => $this->presentTask($updated->load(['project', 'assignee']), false)]);
    }

    public function failTask(Request $request, string $task): JsonResponse
    {
        $data = $request->validate(['agent' => ['required', 'string', 'max:80'], 'reason' => ['required', 'string', 'max:5000']]);
        $model = $this->findTask($task);
        $agent = $this->workingAgent($model, $data['agent']);
        $this->assertAgentCanChange($model);

        $updated = $this->tasks->fail($model, Actor::agent($agent), $data['reason']);

        return response()->json(['data' => $this->presentTask($updated->load(['project', 'assignee']), false)]);
    }

    // ------------------------- Aprovações -------------------------

    public function requestApproval(Request $request): JsonResponse
    {
        $data = $request->validate([
            'agent' => ['required', 'string', 'max:80'],
            'action' => ['required', Rule::enum(ApprovalAction::class)],
            'title' => ['required', 'string', 'max:200'],
            'justification' => ['required', 'string', 'max:5000'],
            'project' => ['nullable', 'string', 'max:60'],
            'task' => ['nullable', 'string', 'max:40'],
            'affected_resources' => ['nullable', 'array', 'max:50'],
            'affected_resources.*' => ['string', 'max:300'],
            'risks' => ['nullable', 'array', 'max:20'],
            'risks.*' => ['string', 'max:500'],
            'payload' => ['nullable', 'array'],
            'expires_in_minutes' => ['nullable', 'integer', 'between:5,10080'],
        ]);
        abort_if(strlen((string) json_encode($data['payload'] ?? [])) > 50_000, 422, 'Payload muito grande.');

        $agent = $this->mcp()->agent($data['agent']);
        $project = ! empty($data['project']) ? $this->projectFor($agent, $data['project']) : null;
        $task = ! empty($data['task']) ? $this->findTask($data['task']) : null;
        if ($task) {
            abort_if($task->kind === 'checkpoint', 422, 'Checkpoints recebem a aprovação do sistema; não anexe solicitações a eles.');
            $this->workingAgent($task, $data['agent']);
            $project ??= $task->project;
        }

        $approval = $this->approvals->request($this->mcp()->organizationId, Actor::agent($agent), [
            ...$data,
            'project_id' => $project?->getKey(),
            'task_id' => $task?->getKey(),
        ]);

        return response()->json(['data' => (new ApprovalResource($approval->load(['project', 'task.project', 'requesterAgent'])))->resolve()], 201);
    }

    public function approvalStatus(string $approval): JsonResponse
    {
        $model = $this->findApproval($approval);

        return response()->json(['data' => (new ApprovalResource($model->load(['project', 'task.project', 'requesterAgent', 'resolver:id,name'])))->resolve()]);
    }

    /** Valida que a operação a executar é exatamente a aprovada e consome a aprovação. */
    public function consumeApproval(Request $request, string $approval): JsonResponse
    {
        $data = $request->validate(['agent' => ['required', 'string', 'max:80'], 'payload' => ['nullable', 'array']]);
        $model = $this->findApproval($approval);
        $agent = $this->mcp()->agent($data['agent']);
        abort_unless($model->requested_by_id === $agent->getKey(), 403, 'Somente o agente solicitante pode usar esta aprovação.');

        $consumed = $this->approvals->consume($model, $data['payload'] ?? [], Actor::agent($agent));

        return response()->json(['data' => ['id' => $consumed->id, 'status' => $consumed->status->value, 'authorized' => true]]);
    }

    // ------------------------- Artefatos -------------------------

    public function uploadArtifact(Request $request): JsonResponse
    {
        $data = $request->validate([
            'agent' => ['required', 'string', 'max:80'],
            'name' => ['required', 'string', 'max:200'],
            'content' => ['required', 'string', 'max:2000000'],
            'mime_type' => ['nullable', 'string', 'max:120', 'regex:/^[a-z]+\/[a-z0-9.+-]+$/i'],
            'task' => ['nullable', 'string', 'max:40'],
            'conversation_id' => ['nullable', 'uuid'],
        ]);
        $agent = $this->mcp()->agent($data['agent']);
        $links = [];

        if (! empty($data['task'])) {
            $task = $this->findTask($data['task']);
            $this->actingAgent($task, $data['agent']);
            $links = ['task_id' => $task->getKey(), 'project_id' => $task->project_id];
        }
        if (! empty($data['conversation_id'])) {
            $conversation = $this->ownedConversation($data['conversation_id']);
            abort_unless($conversation->agentIds()->contains($agent->getKey()), 403, "{$agent->name} não participa desta conversa.");
            $links['conversation_id'] = $conversation->getKey();
        }

        $artifact = $this->artifacts->storeContent($this->mcp()->organizationId, $data['name'], $data['content'], $data['mime_type'] ?? 'text/plain', Actor::agent($agent), $links);
        if (isset($links['task_id'])) {
            TaskChanged::dispatch($this->mcp()->organizationId, $links['task_id'], 'updated');
        }

        return response()->json(['data' => (new ArtifactResource($artifact->load('creatorAgent')))->resolve()], 201);
    }

    public function getArtifact(string $artifact): JsonResponse
    {
        $model = Artifact::query()->where('organization_id', $this->mcp()->organizationId)->findOrFail($artifact);

        if ($model->conversation_id) {
            $this->ownedConversation($model->conversation_id);
        } elseif ($model->project_id) {
            abort_unless($this->scopedProjectIds()->contains($model->project_id), 404);
        } else {
            abort(404);
        }

        return response()->json(['data' => [
            ...(new ArtifactResource($model))->resolve(),
            'content' => $this->artifacts->readText($model),
            'note' => $this->artifacts->readText($model) === null ? 'Conteúdo binário ou maior que 200 KB: não disponível via MCP.' : null,
        ]]);
    }

    // ------------------------- Auxiliares -------------------------

    /** @return Collection<int, string> */
    private function scopedProjectIds(): Collection
    {
        return Project::query()->forOrganization($this->mcp()->organizationId)
            ->whereHas('agents', fn (Builder $q) => $q->whereIn('agents.id', $this->mcp()->agents()->select('id')))
            ->pluck('id');
    }

    private function findTask(string $key): Task
    {
        $query = Task::query()->with('project')->whereIn('project_id', $this->scopedProjectIds());

        if (Str::isUuid($key)) {
            return $query->findOr($key, fn () => abort(404, 'Tarefa não encontrada.'));
        }
        abort_unless(preg_match('/^([A-Za-z0-9]{1,6})-(\d{1,7})$/', $key, $m) === 1, 404, 'Tarefa não encontrada.');

        return $query->where('number', (int) $m[2])
            ->whereHas('project', fn (Builder $q) => $q->where('key', strtoupper($m[1])))
            ->firstOr(fn () => abort(404, 'Tarefa não encontrada.'));
    }

    private function projectFor(Agent $agent, string $slug): Project
    {
        $project = Project::query()->forOrganization($this->mcp()->organizationId)->where('slug', $slug)
            ->firstOr(fn () => abort(404, 'Projeto não encontrado.'));
        abort_unless($project->agents()->whereKey($agent->getKey())->exists(), 403, "{$agent->name} não está vinculado ao projeto {$project->name}.");

        return $project;
    }

    /** Agentes só mudam tarefas em andamento; concluídas, em revisão ou aguardando aprovação são decisão humana. */
    private function assertAgentCanChange(Task $task): void
    {
        abort_unless($task->status->agentCanLeave(), 409, "A tarefa está em \"{$task->status->value}\": somente um humano pode alterá-la agora.");
    }

    /** Agente no escopo do token e vinculado ao projeto da tarefa. */
    private function actingAgent(Task $task, string $selector): Agent
    {
        $agent = $this->mcp()->agent($selector);
        abort_unless($task->project->agents()->whereKey($agent->getKey())->exists(), 403, "{$agent->name} não está vinculado ao projeto da tarefa.");

        return $agent;
    }

    /** Agente responsável ou colaborador da tarefa (necessário para mudar status/progresso). */
    private function workingAgent(Task $task, string $selector): Agent
    {
        $agent = $this->actingAgent($task, $selector);
        $isMember = $task->assignee_agent_id === $agent->getKey() || $task->collaborators()->whereKey($agent->getKey())->exists();
        abort_unless($isMember, 403, "{$agent->name} não é responsável nem colaborador desta tarefa. Use claim_task.");

        return $agent;
    }

    private function findApproval(string $id): Approval
    {
        return Approval::query()->where('organization_id', $this->mcp()->organizationId)
            ->whereIn('requested_by_id', $this->mcp()->agents()->select('id'))
            ->findOr($id, fn () => abort(404, 'Aprovação não encontrada.'));
    }

    private function ownedConversation(string $id): Conversation
    {
        return Conversation::query()->where('organization_id', $this->mcp()->organizationId)
            ->whereHas('participants', fn (Builder $p) => $p->where('participant_type', 'user')->where('participant_id', $this->mcp()->userId))
            ->findOr($id, fn () => abort(404, 'Conversa não encontrada.'));
    }

    /** @return array<string, mixed> */
    private function presentTask(Task $t, bool $full): array
    {
        $base = [
            'identifier' => $t->identifier(),
            'id' => $t->id,
            'title' => $t->title,
            'status' => $t->status->value,
            'priority' => $t->priority->value,
            'project' => $t->project->slug,
            'assignee' => $t->assignee?->slug,
            'progress' => $t->progress,
            'due_at' => $t->due_at?->toIso8601String(),
        ];

        if (! $full) {
            return $base;
        }

        return [
            ...$base,
            'description' => $t->description,
            'acceptance_criteria' => $t->acceptance_criteria,
            'result' => $t->result,
            'parent' => $t->parent?->identifier(),
            'collaborators' => $t->collaborators->pluck('slug'),
            'subtasks' => $t->subtasks->map(fn (Task $s) => ['identifier' => $s->identifier(), 'title' => $s->title, 'status' => $s->status->value]),
            'dependencies' => $t->dependencies->map(fn (Task $d) => ['identifier' => $d->identifier(), 'title' => $d->title, 'status' => $d->status->value]),
            'comments' => $t->comments->map(fn ($c) => [
                'from' => $c->author_type->value === 'agent' ? $c->authorAgent?->name : ($c->authorUser->name ?? 'Sistema'),
                'kind' => $c->kind,
                'body' => $c->body,
                'created_at' => $c->created_at?->toIso8601String(),
            ]),
        ];
    }
}
