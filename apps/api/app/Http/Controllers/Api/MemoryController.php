<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\MemoryResource;
use App\Models\Memory;
use App\Services\ActivityLogger;
use App\Services\KnowledgeAccess;
use App\Support\CurrentOrganization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Revisão humana de memórias: listar, criar, corrigir e excluir. */
class MemoryController extends Controller
{
    public function __construct(private readonly KnowledgeAccess $access, private readonly ActivityLogger $activity) {}

    public function index(Request $request, CurrentOrganization $current): AnonymousResourceCollection
    {
        $data = $request->validate([
            'scope' => ['nullable', Rule::in(Memory::SCOPES)],
            'agent' => ['nullable', 'uuid'],
            'project' => ['nullable', 'uuid'],
            'category' => ['nullable', Rule::in(Memory::CATEGORIES)],
            'q' => ['nullable', 'string', 'max:200'],
        ]);

        $memories = $this->access->memoriesForUser($request->user(), $current->id())
            ->with(['agent', 'project', 'task'])
            ->when($data['scope'] ?? null, fn (Builder $q, $s) => $q->where('scope', $s))
            ->when($data['agent'] ?? null, fn (Builder $q, $a) => $q->where('agent_id', $a))
            ->when($data['project'] ?? null, fn (Builder $q, $p) => $q->where('project_id', $p))
            ->when($data['category'] ?? null, fn (Builder $q, $c) => $q->where('category', $c))
            ->search($data['q'] ?? null)
            ->orderByDesc('importance')->orderByDesc('updated_at')
            ->limit(300)->get();

        return MemoryResource::collection($memories);
    }

    public function store(Request $request, CurrentOrganization $current): MemoryResource
    {
        $data = $this->validated($request, $current, true);
        $memory = Memory::query()->create([...$data, 'organization_id' => $current->id(), 'created_by_type' => 'user', 'created_by_id' => $request->user()->getKey()]);
        $this->activity->byUser($request->user(), 'memory.created', $memory, ['scope' => $memory->scope], $current->id());

        return new MemoryResource($memory->load(['agent', 'project', 'task']));
    }

    public function update(Request $request, CurrentOrganization $current, string $memory): MemoryResource
    {
        $model = $this->access->memoriesForUser($request->user(), $current->id())->findOrFail($memory);
        $model->update($this->validated($request, $current, false));
        $this->activity->byUser($request->user(), 'memory.updated', $model, [], $current->id());

        return new MemoryResource($model->load(['agent', 'project', 'task']));
    }

    public function destroy(Request $request, CurrentOrganization $current, string $memory): Response
    {
        Gate::authorize('manage', $current->organization);
        $model = $this->access->memoriesForUser($request->user(), $current->id())->findOrFail($memory);
        $model->delete();
        $this->activity->byUser($request->user(), 'memory.deleted', null, ['scope' => $model->scope], $current->id());

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, CurrentOrganization $current, bool $creating): array
    {
        $req = $creating ? 'required' : 'sometimes';
        $data = $request->validate([
            'scope' => [$creating ? 'required' : 'prohibited', Rule::in(['agent', 'project', 'organization'])],
            'agent_id' => ['nullable', 'uuid', Rule::requiredIf(fn () => $request->input('scope') === 'agent'), Rule::exists('agents', 'id')->where('organization_id', $current->id())],
            'project_id' => ['nullable', 'uuid', Rule::requiredIf(fn () => $request->input('scope') === 'project'), Rule::exists('projects', 'id')->where('organization_id', $current->id())],
            'category' => ['sometimes', Rule::in(Memory::CATEGORIES)],
            'tags' => ['sometimes', 'array', 'max:20'],
            'tags.*' => ['string', 'max:40'],
            'content' => [$req, 'string', 'max:20000'],
            'importance' => ['sometimes', 'integer', 'between:1,5'],
        ]);
        unset($data['agent_id'], $data['project_id']);
        if ($creating) {
            $data['agent_id'] = $request->input('scope') === 'agent' ? $request->input('agent_id') : null;
            $data['project_id'] = $request->input('scope') === 'project' ? $request->input('project_id') : null;
        }

        return $data;
    }
}
