<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveProjectRequest;
use App\Http\Resources\ProjectResource;
use App\Models\Project;
use App\Services\ActivityLogger;
use App\Support\CurrentOrganization;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class ProjectController extends Controller
{
    public function __construct(private readonly ActivityLogger $activity) {}

    public function index(CurrentOrganization $current): AnonymousResourceCollection
    {
        return ProjectResource::collection(
            Project::query()->forOrganization($current->id())->with('agents')->orderBy('name')->get(),
        );
    }

    public function show(CurrentOrganization $current, string $project): ProjectResource
    {
        return new ProjectResource($this->find($current, $project)->load('agents'));
    }

    public function store(SaveProjectRequest $request, CurrentOrganization $current): ProjectResource
    {
        $project = DB::transaction(function () use ($request, $current) {
            $data = $request->safe()->except('agent_ids');
            $project = Project::query()->create([
                ...$data,
                'organization_id' => $current->id(),
                'slug' => $this->uniqueSlug($current->id(), $data['name']),
                'key' => Project::generateKey($current->id(), $data['name']),
            ]);
            $project->agents()->sync($request->validated('agent_ids', []));
            $this->activity->byUser($request->user(), 'project.created', $project, ['name' => $project->name], $current->id());

            return $project;
        });

        return new ProjectResource($project->load('agents'));
    }

    public function update(SaveProjectRequest $request, CurrentOrganization $current, string $project): ProjectResource
    {
        $model = $this->find($current, $project);

        DB::transaction(function () use ($request, $model, $current) {
            $model->update($request->safe()->except('agent_ids'));
            if ($request->has('agent_ids')) {
                $model->agents()->sync($request->validated('agent_ids'));
            }
            $this->activity->byUser($request->user(), 'project.updated', $model, ['fields' => array_keys($request->validated())], $current->id());
        });

        return new ProjectResource($model->refresh()->load('agents'));
    }

    public function destroy(Request $request, CurrentOrganization $current, string $project): Response
    {
        Gate::authorize('manage', $current->organization);
        $model = $this->find($current, $project);
        $model->delete();
        $this->activity->byUser($request->user(), 'project.archived', $model, ['name' => $model->name], $current->id());

        return response()->noContent();
    }

    private function find(CurrentOrganization $current, string $key): Project
    {
        return Project::query()->forOrganization($current->id())
            ->where(Str::isUuid($key) ? 'id' : 'slug', $key)
            ->firstOrFail();
    }

    private function uniqueSlug(string $organizationId, string $name): string
    {
        $base = Str::slug($name) ?: 'projeto';
        $slug = $base;
        for ($i = 2; Project::withTrashed()->where('organization_id', $organizationId)->where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }
}
