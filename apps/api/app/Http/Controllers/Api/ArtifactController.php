<?php

namespace App\Http\Controllers\Api;

use App\Events\TaskChanged;
use App\Http\Controllers\Controller;
use App\Http\Resources\ArtifactResource;
use App\Http\Resources\MessageResource;
use App\Models\Artifact;
use App\Models\Conversation;
use App\Models\Task;
use App\Services\ArtifactService;
use App\Services\ConversationService;
use App\Support\Actor;
use App\Support\CurrentOrganization;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ArtifactController extends Controller
{
    public function __construct(private readonly ArtifactService $artifacts) {}

    public function index(Request $request, CurrentOrganization $current): AnonymousResourceCollection
    {
        $data = $request->validate(['task' => ['nullable', 'uuid']]);

        return ArtifactResource::collection(Artifact::query()
            ->where('organization_id', $current->id())
            ->whereNull('conversation_id') // anexos de conversas só aparecem dentro da conversa (privacidade)
            ->when($data['task'] ?? null, fn ($q, $t) => $q->where('task_id', $t))
            ->with(['creatorAgent', 'creatorUser:id,name'])
            ->latest()->limit(200)->get());
    }

    public function uploadToTask(Request $request, CurrentOrganization $current, string $task): ArtifactResource
    {
        $request->validate(['file' => ['required', 'file', 'max:'.config('sissa.artifact_max_kb')]]);
        $model = Task::query()->where('organization_id', $current->id())->findOrFail($task);

        $artifact = $this->artifacts->storeUpload($current->id(), $request->file('file'), Actor::user($request->user()), [
            'project_id' => $model->project_id, 'task_id' => $model->getKey(),
        ]);
        TaskChanged::dispatch($current->id(), $model->getKey(), 'updated');

        return new ArtifactResource($artifact->load('creatorUser:id,name'));
    }

    /** Anexo no chat: cria o artefato e a mensagem que o referencia (gera entregas como qualquer mensagem). */
    public function uploadToConversation(Request $request, Conversation $conversation, ConversationService $conversations): MessageResource
    {
        Gate::authorize('send', $conversation);
        $data = $request->validate([
            'file' => ['required', 'file', 'max:'.config('sissa.artifact_max_kb')],
            'body' => ['nullable', 'string', 'max:10000'],
        ]);

        $artifact = $this->artifacts->storeUpload($conversation->organization_id, $request->file('file'), Actor::user($request->user()), [
            'conversation_id' => $conversation->getKey(), 'project_id' => $conversation->project_id,
        ]);

        $message = $conversations->postUserMessage($conversation, $request->user(), trim((string) ($data['body'] ?? '')) ?: "📎 {$artifact->name}", null, [
            'attachments' => [['id' => $artifact->id, 'name' => $artifact->name, 'size' => $artifact->size, 'mime_type' => $artifact->mime_type]],
        ]);
        $artifact->update(['message_id' => $message->getKey()]);

        return new MessageResource($message->load(['senderUser:id,name', 'deliveries.agent']));
    }

    public function download(Request $request, CurrentOrganization $current, Artifact $artifact): StreamedResponse
    {
        abort_unless($artifact->organization_id === $current->id(), 404);
        if ($artifact->conversation_id) {
            // Anexo de conversa: somente participantes.
            abort_unless(Conversation::query()->visibleTo($request->user(), $current->id())->whereKey($artifact->conversation_id)->exists(), 404);
        }

        return $this->artifacts->download($artifact);
    }
}
