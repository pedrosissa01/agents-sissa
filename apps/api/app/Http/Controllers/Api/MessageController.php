<?php

namespace App\Http\Controllers\Api;

use App\Events\MessageUpdated;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreMessageRequest;
use App\Http\Resources\MessageResource;
use App\Models\Conversation;
use App\Services\ConversationService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class MessageController extends Controller
{
    private const PAGE = 50;

    /**
     * Mensagens em ordem cronológica. `before=<id>` carrega as anteriores (scroll para cima).
     */
    public function index(Request $request, Conversation $conversation): AnonymousResourceCollection
    {
        Gate::authorize('view', $conversation);
        $data = $request->validate(['before' => ['nullable', 'uuid']]);

        $query = $conversation->messages()
            ->with(['senderUser:id,name', 'senderAgent', 'replyTo.senderUser:id,name', 'replyTo.senderAgent', 'deliveries.agent'])
            ->orderByDesc('created_at')->orderByDesc('id');

        if (! empty($data['before'])) {
            $pivot = $conversation->messages()->whereKey($data['before'])->firstOrFail();
            $query->where(fn ($q) => $q->where('created_at', '<', $pivot->created_at)
                ->orWhere(fn ($q) => $q->where('created_at', $pivot->created_at)->where('id', '<', $pivot->id)));
        }

        $page = $query->limit(self::PAGE + 1)->get();
        $hasMore = $page->count() > self::PAGE;

        return MessageResource::collection($page->take(self::PAGE)->reverse()->values())
            ->additional(['meta' => ['has_more' => $hasMore]]);
    }

    public function store(StoreMessageRequest $request, Conversation $conversation, ConversationService $service): MessageResource
    {
        $message = $service->postUserMessage(
            $conversation,
            $request->user(),
            $request->validated('body'),
            $request->validated('reply_to_id'),
        );

        return new MessageResource($message->load(['senderUser:id,name', 'replyTo.senderUser:id,name', 'replyTo.senderAgent', 'deliveries.agent']));
    }

    /** Edição da própria mensagem (marca edited_at; tempo real via message.updated). */
    public function update(Request $request, Conversation $conversation, string $message): MessageResource
    {
        Gate::authorize('send', $conversation);
        $data = $request->validate(['body' => ['required', 'string', 'max:10000']]);
        $model = $conversation->messages()->whereKey($message)->firstOrFail();
        abort_unless($model->sender_type->value === 'user' && $model->sender_id === $request->user()->getKey(), 403, 'Só é possível editar as próprias mensagens.');

        $model->update(['body' => trim($data['body']), 'edited_at' => now()]);
        MessageUpdated::dispatch($model, $conversation->userIds()->all());

        return new MessageResource($model->load(['senderUser:id,name', 'replyTo.senderUser:id,name', 'replyTo.senderAgent', 'deliveries.agent']));
    }

    public function search(Request $request, Conversation $conversation): AnonymousResourceCollection
    {
        Gate::authorize('view', $conversation);
        $data = $request->validate(['q' => ['required', 'string', 'min:2', 'max:200']]);

        return MessageResource::collection($conversation->messages()
            ->where('sender_type', '!=', 'system')
            ->where('body', 'ilike', '%'.addcslashes($data['q'], '%_\\').'%')
            ->with(['senderUser:id,name', 'senderAgent', 'replyTo.senderUser:id,name', 'replyTo.senderAgent', 'deliveries.agent'])
            ->latest()->limit(50)->get());
    }

    /** Exporta a conversa em Markdown. */
    public function export(Request $request, Conversation $conversation): Response
    {
        Gate::authorize('view', $conversation);
        $conversation->load(['participants.agent', 'participants.user:id,name']);
        $title = $conversation->title ?? $conversation->participants->first(fn ($p) => $p->participant_type->value === 'agent')?->agent->name ?? 'Conversa';

        $lines = ["# {$title}", '', '_Exportado em '.now()->format('d/m/Y H:i').' — Sissa Agents_', ''];
        $conversation->messages()->with(['senderUser:id,name', 'senderAgent'])->orderBy('created_at')->orderBy('id')
            ->chunk(500, function ($messages) use (&$lines) {
                foreach ($messages as $m) {
                    $who = MessageResource::sender($m)['name'] ?? 'Sistema';
                    $when = $m->created_at?->format('d/m/Y H:i');
                    $lines[] = $m->sender_type->value === 'system' ? "> _{$m->body}_ ({$when})" : "**{$who}** · {$when}".($m->edited_at ? ' _(editada)_' : '')."\n\n{$m->body}";
                    $lines[] = '';
                }
            });

        $filename = Str::slug($title).'-'.now()->format('Y-m-d').'.md';

        return response(implode("\n", $lines), 200, [
            'Content-Type' => 'text/markdown; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }
}
