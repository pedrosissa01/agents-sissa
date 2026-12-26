<?php

namespace App\Http\Controllers\Api;

use App\Enums\AgentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\PublishAgentVersionRequest;
use App\Http\Requests\SaveAgentRequest;
use App\Http\Resources\AgentResource;
use App\Models\Agent;
use App\Models\AgentVersion;
use App\Services\ActivityLogger;
use App\Support\CurrentOrganization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class AgentController extends Controller
{
    public function __construct(private readonly ActivityLogger $activity) {}

    public function index(CurrentOrganization $current): AnonymousResourceCollection
    {
        return AgentResource::collection(
            Agent::query()->forOrganization($current->id())->orderBy('created_at')->orderBy('id')->get(),
        );
    }

    public function show(CurrentOrganization $current, string $agent): AgentResource
    {
        return new AgentResource($this->find($current, $agent)->load(['currentVersion', 'projects:id,slug,name,color']));
    }

    public function store(SaveAgentRequest $request, CurrentOrganization $current): AgentResource
    {
        $agent = DB::transaction(function () use ($request, $current) {
            $data = $request->safe()->except(['system_prompt', 'instructions']);
            $agent = Agent::query()->create([
                ...$data,
                'organization_id' => $current->id(),
                'slug' => $this->uniqueSlug($current->id(), $data['name']),
                'status' => AgentStatus::Offline,
                'is_system' => false,
            ]);
            $agent->publishVersion($request->validated('system_prompt'), $request->validated('instructions'), [], $request->user());
            $this->activity->byUser($request->user(), 'agent.created', $agent, ['name' => $agent->name], $current->id());

            return $agent;
        });

        return new AgentResource($agent->load('currentVersion'));
    }

    public function update(SaveAgentRequest $request, CurrentOrganization $current, string $agent): AgentResource
    {
        $model = $this->find($current, $agent);
        $model->update($request->validated());
        $this->activity->byUser($request->user(), 'agent.updated', $model, ['fields' => array_keys($request->validated())], $current->id());

        return new AgentResource($model->load('currentVersion'));
    }

    public function destroy(Request $request, CurrentOrganization $current, string $agent): Response
    {
        Gate::authorize('manage', $current->organization);
        $model = $this->find($current, $agent);
        abort_if($model->is_system, 422, 'Agentes oficiais não podem ser excluídos.');
        $model->delete();
        $this->activity->byUser($request->user(), 'agent.deleted', $model, ['name' => $model->name], $current->id());

        return response()->noContent();
    }

    public function versions(CurrentOrganization $current, string $agent): JsonResponse
    {
        $model = $this->find($current, $agent);

        return response()->json(['data' => $model->versions()->with('creator:id,name')->orderByDesc('version')->get()
            ->map(fn (AgentVersion $v) => [
                'id' => $v->id,
                'version' => $v->version,
                'system_prompt' => $v->system_prompt,
                'instructions' => $v->instructions,
                'created_by' => $v->creator?->name,
                'created_at' => $v->created_at?->toIso8601String(),
                'current' => $v->id === $model->current_version_id,
            ])]);
    }

    public function publishVersion(PublishAgentVersionRequest $request, CurrentOrganization $current, string $agent): AgentResource
    {
        $model = $this->find($current, $agent);
        $version = DB::transaction(fn () => $model->publishVersion(
            $request->validated('system_prompt'), $request->validated('instructions'), [], $request->user(),
        ));
        $this->activity->byUser($request->user(), 'agent.version_published', $model, ['version' => $version->version], $current->id());

        return new AgentResource($model->refresh()->load('currentVersion'));
    }

    /** Restaurar = publicar uma nova versão com o conteúdo de uma anterior (histórico imutável). */
    public function restoreVersion(Request $request, CurrentOrganization $current, string $agent, string $version): AgentResource
    {
        Gate::authorize('manage', $current->organization);
        $model = $this->find($current, $agent);
        $old = $model->versions()->whereKey($version)->firstOrFail();

        $new = DB::transaction(fn () => $model->publishVersion($old->system_prompt, $old->instructions, ['restored_from' => $old->version], $request->user()));
        $this->activity->byUser($request->user(), 'agent.version_restored', $model, ['from' => $old->version, 'version' => $new->version], $current->id());

        return new AgentResource($model->refresh()->load('currentVersion'));
    }

    private function find(CurrentOrganization $current, string $key): Agent
    {
        return Agent::query()->forOrganization($current->id())
            ->where(Str::isUuid($key) ? 'id' : 'slug', $key)
            ->firstOrFail();
    }

    private function uniqueSlug(string $organizationId, string $name): string
    {
        $base = Str::slug($name) ?: 'agente';
        $slug = $base;
        for ($i = 2; Agent::withTrashed()->where('organization_id', $organizationId)->where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }
}
