<?php

namespace App\Services;

use App\Models\KnowledgeDocument;
use App\Support\Actor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Smalot\PdfParser\Parser;

/**
 * Base de conhecimento: cada alteração de conteúdo gera uma versão imutável.
 */
class KnowledgeService
{
    public const MAX_CONTENT = 2_000_000;

    public function __construct(
        private readonly ActivityLogger $activity,
        private readonly ArtifactService $artifacts,
    ) {}

    /** @param array{project_id?: string|null, folder?: string|null, title: string, content: string, tags?: array<int, string>, kind?: string, artifact_id?: string|null} $data */
    public function create(string $organizationId, array $data, Actor $actor): KnowledgeDocument
    {
        return DB::transaction(function () use ($organizationId, $data, $actor) {
            $doc = KnowledgeDocument::query()->create([
                'organization_id' => $organizationId,
                'project_id' => $data['project_id'] ?? null,
                'folder' => $this->normalizeFolder($data['folder'] ?? ''),
                'title' => $data['title'],
                'kind' => $data['kind'] ?? 'markdown',
                'content' => $data['content'],
                'tags' => $data['tags'] ?? [],
                'artifact_id' => $data['artifact_id'] ?? null,
                'version' => 1,
                'created_by_type' => $actor->type,
                'created_by_id' => $actor->id,
                'updated_by_type' => $actor->type,
                'updated_by_id' => $actor->id,
            ]);
            $this->snapshot($doc, $actor, 'Versão inicial');
            $this->activity->log('knowledge.created', $organizationId, $actor->type, $actor->id, $doc, ['title' => $doc->title]);

            return $doc;
        });
    }

    /** @param array{title?: string, content?: string, folder?: string|null, tags?: array<int, string>, project_id?: string|null} $data */
    public function update(KnowledgeDocument $doc, array $data, Actor $actor, ?string $summary = null): KnowledgeDocument
    {
        return DB::transaction(function () use ($doc, $data, $actor, $summary) {
            $doc = KnowledgeDocument::query()->lockForUpdate()->findOrFail($doc->getKey());
            if (array_key_exists('folder', $data)) {
                $data['folder'] = $this->normalizeFolder($data['folder']);
            }
            $doc->fill($data);
            $contentChanged = $doc->isDirty(['title', 'content']);

            if ($contentChanged) {
                $doc->version++;
            }
            $doc->forceFill(['updated_by_type' => $actor->type, 'updated_by_id' => $actor->id])->save();

            if ($contentChanged) {
                $this->snapshot($doc, $actor, $summary);
                $this->activity->log('knowledge.updated', $doc->organization_id, $actor->type, $actor->id, $doc, ['title' => $doc->title, 'version' => $doc->version]);
            }

            return $doc;
        });
    }

    public function restore(KnowledgeDocument $doc, int $version, Actor $actor): KnowledgeDocument
    {
        $old = $doc->versions()->where('version', $version)->firstOrFail();

        return $this->update($doc, ['title' => $old->title, 'content' => $old->content], $actor, "Restaurada a partir da v{$version}");
    }

    /**
     * Importa arquivo .md/.txt/.pdf: guarda o original como artefato e extrai o texto.
     *
     * @param  array{project_id?: string|null, folder?: string|null, tags?: array<int, string>}  $data
     */
    public function import(string $organizationId, UploadedFile $file, array $data, Actor $actor): KnowledgeDocument
    {
        $ext = strtolower($file->getClientOriginalExtension());
        $kind = match ($ext) {
            'md', 'markdown' => 'markdown',
            'txt' => 'text',
            'pdf' => 'pdf',
            default => throw ValidationException::withMessages(['file' => 'Formatos aceitos: .md, .txt, .pdf.']),
        };

        if ($kind === 'pdf' && $file->getSize() > (int) config('sissa.pdf_import_max_kb') * 1024) {
            throw ValidationException::withMessages(['file' => 'PDF grande demais para importação (máx. '.(int) (config('sissa.pdf_import_max_kb') / 1024).' MB).']);
        }
        $content = $kind === 'pdf' ? $this->extractPdf($file->getRealPath()) : (string) file_get_contents($file->getRealPath());
        $content = mb_convert_encoding($content, 'UTF-8', 'UTF-8');
        if (trim($content) === '') {
            throw ValidationException::withMessages(['file' => 'Não foi possível extrair texto do arquivo.']);
        }

        $artifact = $this->artifacts->storeUpload($organizationId, $file, $actor, ['project_id' => $data['project_id'] ?? null]);

        return $this->create($organizationId, [
            ...$data,
            'title' => pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME) ?: 'Documento',
            'content' => mb_substr($content, 0, self::MAX_CONTENT),
            'kind' => $kind,
            'artifact_id' => $artifact->getKey(),
        ], $actor);
    }

    private function extractPdf(string $path): string
    {
        try {
            return (new Parser)->parseFile($path)->getText();
        } catch (\Throwable) {
            throw ValidationException::withMessages(['file' => 'PDF inválido ou protegido.']);
        }
    }

    private function snapshot(KnowledgeDocument $doc, Actor $actor, ?string $summary): void
    {
        $doc->versions()->create([
            'version' => $doc->version,
            'title' => $doc->title,
            'content' => $doc->content,
            'summary' => $summary,
            'created_by_type' => $actor->type,
            'created_by_id' => $actor->id,
        ]);
    }

    /** Pasta como caminho "A/B/C": sem "..", barras duplicadas ou espaços nas pontas. */
    public function normalizeFolder(?string $folder): string
    {
        $parts = array_filter(array_map('trim', explode('/', str_replace('\\', '/', (string) $folder))), fn ($p) => $p !== '' && $p !== '.' && $p !== '..');

        return mb_substr(implode('/', $parts), 0, 200);
    }
}
