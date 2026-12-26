<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ActivityLogResource;
use App\Models\ActivityLog;
use App\Support\CurrentOrganization;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ActivityController extends Controller
{
    public function index(Request $request, CurrentOrganization $current): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'event' => ['nullable', 'string', 'max:60'],
            'actor_type' => ['nullable', 'in:user,agent,system'],
        ]);

        $activities = ActivityLog::query()
            ->forOrganization($current->id())
            ->when($validated['event'] ?? null, fn ($q, $e) => $q->where('event', 'like', addcslashes($e, '%_\\').'%'))
            ->when($validated['actor_type'] ?? null, fn ($q, $t) => $q->where('actor_type', $t))
            ->with('actorUser:id,name')
            ->latest('created_at')
            ->orderByDesc('id') // desempate estável (UUID v7 é ordenado no tempo)
            ->cursorPaginate($validated['limit'] ?? 20);

        return ActivityLogResource::collection($activities);
    }

    /** Exportação CSV da auditoria (owner/admin). */
    public function export(Request $request, CurrentOrganization $current): StreamedResponse
    {
        Gate::authorize('manage', $current->organization);
        $days = (int) ($request->validate(['days' => ['nullable', 'integer', 'between:1,365']])['days'] ?? 30);

        return response()->streamDownload(function () use ($current, $days) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['data', 'evento', 'ator_tipo', 'ator_id', 'assunto_tipo', 'assunto_id', 'ip', 'propriedades'], escape: '');
            ActivityLog::query()->forOrganization($current->id())->where('created_at', '>=', now()->subDays($days))
                ->orderBy('created_at')->chunk(500, function ($rows) use ($out) {
                    foreach ($rows as $a) {
                        fputcsv($out, [
                            $a->created_at?->toIso8601String(), $a->event, $a->actor_type->value, $a->actor_id,
                            $a->subject_type, $a->subject_id, $a->ip_address, json_encode($a->properties, JSON_UNESCAPED_UNICODE),
                        ], escape: '');
                    }
                });
            fclose($out);
        }, 'auditoria-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
