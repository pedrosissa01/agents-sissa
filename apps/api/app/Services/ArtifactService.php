<?php

namespace App\Services;

use App\Models\Artifact;
use App\Support\Actor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Armazenamento de artefatos. O caminho é sempre gerado no servidor
 * (<org>/<aaaa-mm>/<uuid>) — nomes enviados servem só para exibição/download,
 * eliminando path traversal.
 */
class ArtifactService
{
    public function __construct(private readonly ActivityLogger $activity) {}

    /** @param array{project_id?: string|null, task_id?: string|null, conversation_id?: string|null, message_id?: string|null} $links */
    public function storeContent(string $organizationId, string $name, string $content, string $mime, Actor $actor, array $links = []): Artifact
    {
        $this->assertQuota($organizationId, strlen($content));
        $disk = (string) config('sissa.artifacts_disk');
        $id = (string) Str::uuid7();
        $path = $organizationId.'/'.now()->format('Y-m').'/'.$id;
        Storage::disk($disk)->put($path, $content);

        return $this->record($id, $organizationId, $name, $mime, strlen($content), hash('sha256', $content), $disk, $path, $actor, $links);
    }

    /** @param array{project_id?: string|null, task_id?: string|null, conversation_id?: string|null, message_id?: string|null} $links */
    public function storeUpload(string $organizationId, UploadedFile $file, Actor $actor, array $links = []): Artifact
    {
        $this->assertQuota($organizationId, (int) $file->getSize());
        $disk = (string) config('sissa.artifacts_disk');
        $id = (string) Str::uuid7();
        $dir = $organizationId.'/'.now()->format('Y-m');
        Storage::disk($disk)->putFileAs($dir, $file, $id);

        return $this->record(
            $id, $organizationId, $file->getClientOriginalName(), $file->getMimeType() ?: 'application/octet-stream',
            (int) $file->getSize(), (string) hash_file('sha256', $file->getRealPath()), $disk, $dir.'/'.$id, $actor, $links,
        );
    }

    public function download(Artifact $artifact): StreamedResponse
    {
        return Storage::disk($artifact->disk)->download($artifact->path, $this->safeName($artifact->name), [
            'Content-Type' => $artifact->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            // Nunca renderizar inline (evita HTML/SVG ativo na origem da aplicação).
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }

    /** Conteúdo textual (para agentes via MCP), limitado. */
    public function readText(Artifact $artifact, int $maxBytes = 200_000): ?string
    {
        $isText = str_starts_with($artifact->mime_type, 'text/')
            || in_array($artifact->mime_type, ['application/json', 'application/xml', 'application/x-yaml', 'application/javascript'], true);

        if (! $isText || $artifact->size > $maxBytes) {
            return null;
        }

        return Storage::disk($artifact->disk)->get($artifact->path);
    }

    public function safeName(string $name): string
    {
        $name = Str::of(basename(str_replace('\\', '/', $name)))->replaceMatches('/[^\pL\pN._ -]+/u', '_')->limit(150, '')->trim()->toString();

        return $name !== '' ? $name : 'arquivo';
    }

    /** Cota de armazenamento por organização (evita abuso por agentes ou uploads). */
    public function assertQuota(string $organizationId, int $incomingBytes): void
    {
        $used = (int) Artifact::query()->where('organization_id', $organizationId)->sum('size');
        $limit = (int) config('sissa.artifact_quota_mb') * 1024 * 1024;
        abort_if($used + $incomingBytes > $limit, 413, 'Cota de armazenamento de artefatos da organização atingida.');
    }

    /** @param array<string, string|null> $links */
    private function record(string $id, string $organizationId, string $name, string $mime, int $size, string $sha, string $disk, string $path, Actor $actor, array $links): Artifact
    {
        $artifact = (new Artifact)->forceFill([
            'id' => $id,
            'organization_id' => $organizationId,
            ...array_intersect_key($links, array_flip(['project_id', 'task_id', 'conversation_id', 'message_id'])),
            'name' => $this->safeName($name),
            'mime_type' => Str::limit($mime, 115, ''),
            'size' => $size,
            'sha256' => $sha,
            'disk' => $disk,
            'path' => $path,
            'created_by_type' => $actor->type,
            'created_by_id' => $actor->id,
        ]);
        $artifact->save();

        $this->activity->log('artifact.uploaded', $organizationId, $actor->type, $actor->id, $artifact, ['name' => $artifact->name, 'size' => $size]);

        return $artifact;
    }
}
