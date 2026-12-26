<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\CommandResource;
use App\Models\Command;
use App\Models\Project;
use App\Services\CommandService;
use App\Support\Actor;
use App\Support\CurrentOrganization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Central de comando: pedidos ao Atlas e execuções de workflows. */
class CommandController extends Controller
{
    public function __construct(private readonly CommandService $commands) {}

    public function index(CurrentOrganization $current): AnonymousResourceCollection
    {
        return CommandResource::collection(Command::query()->where('organization_id', $current->id())
            ->with(['project', 'workflow', 'requester:id,name', 'steps.assignee', 'steps.project'])
            ->latest()->limit(100)->get());
    }

    public function show(CurrentOrganization $current, string $command): CommandResource
    {
        return (new CommandResource($this->load($current, $command)))->detailed();
    }

    public function store(Request $request, CurrentOrganization $current): JsonResponse
    {
        $data = $request->validate([
            'project_id' => ['required', 'uuid', Rule::exists('projects', 'id')->where('organization_id', $current->id())->whereNull('deleted_at')],
            'request' => ['required', 'string', 'min:5', 'max:10000'],
            'title' => ['nullable', 'string', 'max:200'],
            'max_parallel' => ['nullable', 'integer', 'between:1,5'],
        ]);
        $project = Project::query()->findOrFail($data['project_id']);
        $title = $data['title'] ?? Str::limit(preg_replace('/\s+/', ' ', $data['request']) ?? '', 80);

        $command = $this->commands->create($project, $request->user(), $title, $data['request'], $data['max_parallel'] ?? 3);

        return (new CommandResource($this->load($current, $command->id)))->detailed()->response()->setStatusCode(201);
    }

    public function cancel(Request $request, CurrentOrganization $current, string $command): CommandResource
    {
        $model = Command::query()->where('organization_id', $current->id())->findOrFail($command);
        abort_if(in_array($model->status, ['completed', 'cancelled'], true), 409, 'Comando já encerrado.');
        abort_unless($model->requested_by === $request->user()->getKey() || $request->user()->can('manage', $current->organization), 403, 'Somente quem solicitou ou um administrador pode cancelar.');
        $this->commands->cancel($model, $request->user());

        return (new CommandResource($this->load($current, $command)))->detailed();
    }

    public function note(Request $request, CurrentOrganization $current, string $command): CommandResource
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']]);
        $model = Command::query()->where('organization_id', $current->id())->findOrFail($command);
        $this->commands->addUpdate($model, Actor::user($request->user()), $data['body']);

        return (new CommandResource($this->load($current, $command)))->detailed();
    }

    private function load(CurrentOrganization $current, string $id): Command
    {
        return Command::query()->where('organization_id', $current->id())
            ->with(['project', 'workflow', 'requester:id,name', 'steps.assignee', 'steps.project', 'steps.dependencies', 'updates.authorAgent', 'updates.authorUser:id,name'])
            ->findOrFail($id);
    }
}
