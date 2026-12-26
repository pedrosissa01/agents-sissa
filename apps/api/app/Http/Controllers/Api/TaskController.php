<?php

namespace App\Http\Controllers\Api;

use App\Enums\TaskStatus;
use App\Events\TaskChanged;
use App\Http\Controllers\Controller;
use App\Http\Requests\SaveTaskRequest;
use App\Http\Resources\TaskResource;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Project;
use App\Models\Task;
use App\Services\TaskService;
use App\Support\Actor;
use App\Support\CurrentOrganization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class TaskController extends Controller
{
    public function __construct(private readonly TaskService $tasks) {}

    public function index(Request $request, CurrentOrganization $current): AnonymousResourceCollection
    {
        $data = $request->validate([
            'project' => ['nullable', 'string', 'max:60'],
            'status' => ['nullable', 'array'],
            'status.*' => [Rule::enum(TaskStatus::class)],
            'assignee' => ['nullable', 'string', 'max:80'],
            'q' => ['nullable', 'string', 'max:120'],
            'top_level' => ['nullable', 'boolean'],
        ]);

        $tasks = Task::query()->forOrganization($current->id())
            ->with(['project', 'assignee', 'collaborators'])
            ->withCount(['subtasks', 'subtasks as subtasks_done_count' => fn (Builder $q) => $q->where('status', TaskStatus::Done->value)])
            ->when($data['project'] ?? null, fn (Builder $q, $p) => $q->whereHas('project', fn (Builder $w) => $w->where(Str::isUuid($p) ? 'id' : 'slug', $p)))
            ->when($data['status'] ?? null, fn (Builder $q, $s) => $q->whereIn('status', $s))
            ->when($data['assignee'] ?? null, fn (Builder $q, $a) => $q->whereHas('assignee', fn (Builder $w) => $w->where(Str::isUuid($a) ? 'id' : 'slug', $a)))
            ->when($data['q'] ?? null, fn (Builder $q, $term) => $q->where(fn (Builder $w) => $w
                ->where('title', 'ilike', '%'.addcslashes($term, '%_\\').'%')
                ->orWhere('description', 'ilike', '%'.addcslashes($term, '%_\\').'%')))
            ->when($request->boolean('top_level'), fn (Builder $q) => $q->whereNull('parent_id'))
            ->orderBy('position')->orderByDesc('updated_at')
            ->limit(500)
            ->get();

        return TaskResource::collection($tasks);
    }

    public function show(CurrentOrganization $current, string $task): TaskResource
    {
        return new TaskResource($this->find($current, $task)->load($this->detail()));
    }

    public function store(SaveTaskRequest $request, CurrentOrganization $current): TaskResource
    {
        $project = Project::query()->forOrganization($current->id())->findOrFail($request->validated('project_id'));
        $data = $request->taskData();

        if (! empty($data['source_message_id'])) {
            // A mensagem de origem precisa ser de uma conversa visível ao usuário.
            $message = Message::query()->findOrFail($data['source_message_id']);
            abort_unless(Conversation::query()->visibleTo($request->user(), $current->id())->whereKey($message->conversation_id)->exists(), 404);
        }

        $task = $this->tasks->create($project, $data, Actor::user($request->user()), $request->validated('collaborator_ids', []));

        return new TaskResource($task->load($this->detail()));
    }

    public function update(SaveTaskRequest $request, CurrentOrganization $current, string $task): TaskResource
    {
        $model = $this->find($current, $task);
        $data = $request->taskData();
        if (isset($data['status']) && $data['status'] !== $model->status->value) {
            // Checkpoints só avançam pela central de aprovações; sair de "aguardando aprovação" exige permissão de gestão.
            abort_if($model->kind === 'checkpoint' && $data['status'] !== 'cancelled', 422, 'Checkpoints são concluídos pela aprovação em Aprovações.');
            if ($model->status->value === 'awaiting_approval') {
                Gate::authorize('manage', $current->organization);
            }
        }
        $updated = $this->tasks->update($model, $data, Actor::user($request->user()));

        if ($request->has('collaborator_ids')) {
            foreach ($request->validated('collaborator_ids') as $id) {
                abort_unless($model->project->agents()->whereKey($id)->exists(), 422, 'Colaborador não vinculado ao projeto.');
            }
            $updated->collaborators()->sync($request->validated('collaborator_ids'));
        }

        return new TaskResource($updated->load($this->detail()));
    }

    public function destroy(Request $request, CurrentOrganization $current, string $task): Response
    {
        Gate::authorize('manage', $current->organization);
        $model = $this->find($current, $task);
        $model->delete();
        TaskChanged::dispatch($current->id(), $model->getKey(), 'deleted');

        return response()->noContent();
    }

    public function comment(Request $request, CurrentOrganization $current, string $task): TaskResource
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:20000']]);
        $model = $this->find($current, $task);
        $this->tasks->comment($model, Actor::user($request->user()), trim($data['body']));

        return new TaskResource($model->refresh()->load($this->detail()));
    }

    public function addDependency(Request $request, CurrentOrganization $current, string $task): TaskResource
    {
        $data = $request->validate(['depends_on' => ['required', 'string', 'max:40']]);
        $model = $this->find($current, $task);
        $this->tasks->addDependency($model, $this->find($current, $data['depends_on']), Actor::user($request->user()));

        return new TaskResource($model->refresh()->load($this->detail()));
    }

    public function removeDependency(Request $request, CurrentOrganization $current, string $task, string $dependency): TaskResource
    {
        $model = $this->find($current, $task);
        $this->tasks->removeDependency($model, $this->find($current, $dependency), Actor::user($request->user()));

        return new TaskResource($model->refresh()->load($this->detail()));
    }

    /** @return array<int|string, mixed> */
    private function detail(): array
    {
        return ['project', 'parent.project', 'assignee', 'collaborators', 'dependencies.project', 'dependents.project', 'subtasks.project', 'subtasks.assignee',
            'comments.authorUser:id,name', 'comments.authorAgent', 'events'];
    }

    /** Aceita UUID ou identificador legível (ex.: CAS-12). */
    private function find(CurrentOrganization $current, string $key): Task
    {
        $query = Task::query()->forOrganization($current->id());

        if (Str::isUuid($key)) {
            return $query->findOrFail($key);
        }

        abort_unless(preg_match('/^([A-Za-z0-9]{1,6})-(\d{1,7})$/', $key, $m) === 1, 404);

        return $query->where('number', (int) $m[2])
            ->whereHas('project', fn (Builder $q) => $q->where('key', strtoupper($m[1])))
            ->firstOrFail();
    }
}
