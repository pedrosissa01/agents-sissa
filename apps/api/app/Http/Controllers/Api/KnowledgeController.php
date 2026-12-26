<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\KnowledgeDocumentResource;
use App\Models\KnowledgeDocument;
use App\Models\KnowledgeVersion;
use App\Services\KnowledgeService;
use App\Support\Actor;
use App\Support\CurrentOrganization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class KnowledgeController extends Controller
{
    public function __construct(private readonly KnowledgeService $knowledge) {}

    public function index(Request $request, CurrentOrganization $current): AnonymousResourceCollection
    {
        $data = $request->validate([
            'project' => ['nullable', 'string', 'max:60'],
            'folder' => ['nullable', 'string', 'max:200'],
            'q' => ['nullable', 'string', 'max:200'],
            'tag' => ['nullable', 'string', 'max:40'],
        ]);

        $docs = KnowledgeDocument::query()->where('organization_id', $current->id())
            ->with('project')
            ->when(($data['project'] ?? null) === 'org', fn (Builder $q) => $q->whereNull('project_id'))
            ->when(($data['project'] ?? 'org') !== 'org', fn (Builder $q) => $q->whereHas('project', fn (Builder $p) => $p->where('slug', $data['project'])))
            ->when(isset($data['folder']), fn (Builder $q) => $q->where(fn (Builder $f) => $f->where('folder', $data['folder'])->orWhere('folder', 'like', addcslashes((string) $data['folder'], '%_\\').'/%')))
            ->when($data['tag'] ?? null, fn (Builder $q, $t) => $q->whereJsonContains('tags', $t))
            ->search($data['q'] ?? null)
            ->orderBy('folder')->orderBy('title')
            ->limit(500)->get();

        return KnowledgeDocumentResource::collection($docs->map(fn ($d) => (new KnowledgeDocumentResource($d))->summary()));
    }

    public function show(CurrentOrganization $current, string $document): KnowledgeDocumentResource
    {
        return new KnowledgeDocumentResource($this->find($current, $document)->load('project'));
    }

    public function store(Request $request, CurrentOrganization $current): KnowledgeDocumentResource
    {
        $data = $request->validate($this->rules($current, true));
        $doc = $this->knowledge->create($current->id(), $data, Actor::user($request->user()));

        return new KnowledgeDocumentResource($doc->load('project'));
    }

    public function import(Request $request, CurrentOrganization $current): KnowledgeDocumentResource
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'max:'.config('sissa.artifact_max_kb'), 'mimes:md,txt,pdf,markdown'],
            ...array_intersect_key($this->rules($current, false), array_flip(['project_id', 'folder', 'tags', 'tags.*'])),
        ]);
        $doc = $this->knowledge->import($current->id(), $request->file('file'), Arr::except($data, ['file']), Actor::user($request->user()));

        return new KnowledgeDocumentResource($doc->load('project'));
    }

    public function update(Request $request, CurrentOrganization $current, string $document): KnowledgeDocumentResource
    {
        $data = $request->validate([...$this->rules($current, false), 'summary' => ['nullable', 'string', 'max:300']]);
        $doc = $this->knowledge->update($this->find($current, $document), Arr::except($data, ['summary']), Actor::user($request->user()), $data['summary'] ?? null);

        return new KnowledgeDocumentResource($doc->load('project'));
    }

    public function destroy(CurrentOrganization $current, string $document): Response
    {
        Gate::authorize('manage', $current->organization);
        $this->find($current, $document)->delete();

        return response()->noContent();
    }

    public function versions(CurrentOrganization $current, string $document): JsonResponse
    {
        $doc = $this->find($current, $document);

        return response()->json(['data' => $doc->versions()->get()->map(fn (KnowledgeVersion $v) => [
            'version' => $v->version,
            'title' => $v->title,
            'content' => $v->content,
            'summary' => $v->summary,
            'created_by_type' => $v->created_by_type->value,
            'created_at' => $v->created_at?->toIso8601String(),
            'current' => $v->version === $doc->version,
        ])]);
    }

    public function restore(Request $request, CurrentOrganization $current, string $document, int $version): KnowledgeDocumentResource
    {
        $doc = $this->knowledge->restore($this->find($current, $document), $version, Actor::user($request->user()));

        return new KnowledgeDocumentResource($doc->load('project'));
    }

    public function folders(CurrentOrganization $current): JsonResponse
    {
        return response()->json(['data' => KnowledgeDocument::query()->where('organization_id', $current->id())
            ->where('folder', '!=', '')->distinct()->orderBy('folder')->pluck('folder')]);
    }

    private function find(CurrentOrganization $current, string $id): KnowledgeDocument
    {
        return KnowledgeDocument::query()->where('organization_id', $current->id())->findOrFail($id);
    }

    /** @return array<string, mixed> */
    private function rules(CurrentOrganization $current, bool $creating): array
    {
        return [
            'title' => [$creating ? 'required' : 'sometimes', 'string', 'min:1', 'max:200'],
            'content' => [$creating ? 'required' : 'sometimes', 'string', 'max:'.KnowledgeService::MAX_CONTENT],
            'project_id' => ['nullable', 'uuid', Rule::exists('projects', 'id')->where('organization_id', $current->id())->whereNull('deleted_at')],
            'folder' => ['nullable', 'string', 'max:200'],
            'tags' => ['sometimes', 'array', 'max:20'],
            'tags.*' => ['string', 'max:40'],
        ];
    }
}
