<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Approval;
use App\Models\Command;
use App\Models\Message;
use App\Models\Task;
use App\Models\ToolExecution;
use App\Services\ConversationService;
use App\Services\KillSwitch;
use App\Services\McpPresence;
use App\Support\CurrentOrganization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Utilização com dados REAIS do sistema. Tokens, custos e cota do plano Max
 * não são informados pelo Claude Code ao servidor MCP — exibidos como indisponíveis.
 */
class UsageController extends Controller
{
    public function __invoke(Request $request, CurrentOrganization $current, McpPresence $presence, KillSwitch $killSwitch): JsonResponse
    {
        $days = (int) ($request->validate(['days' => ['nullable', 'integer', 'in:7,30,90']])['days'] ?? 30);
        $org = $current->id();
        $since = now()->subDays($days)->startOfDay();

        $calls = ToolExecution::query()->where('organization_id', $org)->where('created_at', '>=', $since);

        $perDay = (clone $calls)->selectRaw("to_char(date_trunc('day', created_at), 'YYYY-MM-DD') as day, count(*) as calls, sum(case when status >= 400 then 1 else 0 end) as errors")
            ->groupBy('day')->orderBy('day')->get()->keyBy('day');
        $series = collect(range($days - 1, 0))->map(function (int $i) use ($perDay) {
            $day = now()->subDays($i)->format('Y-m-d');

            return ['day' => $day, 'calls' => (int) ($perDay[$day]->calls ?? 0), 'errors' => (int) ($perDay[$day]->errors ?? 0)];
        })->values();

        $byTool = (clone $calls)->selectRaw('tool, count(*) as calls, round(avg(duration_ms)) as avg_ms, sum(case when status >= 400 then 1 else 0 end) as errors')
            ->groupBy('tool')->orderByDesc('calls')->limit(15)->get();

        $repliesByAgent = Message::query()->join('conversations', 'conversations.id', '=', 'messages.conversation_id')
            ->join('agents', 'agents.id', '=', 'messages.sender_id')
            ->where('conversations.organization_id', $org)->where('messages.sender_type', 'agent')->where('messages.created_at', '>=', $since)
            ->selectRaw('agents.slug, agents.name, agents.avatar_path, count(*) as replies')->groupBy('agents.slug', 'agents.name', 'agents.avatar_path')
            ->orderByDesc('replies')->get();

        $tasksByProject = Task::query()->join('projects', 'projects.id', '=', 'tasks.project_id')
            ->where('tasks.organization_id', $org)->where('tasks.updated_at', '>=', $since)
            ->selectRaw("projects.name, projects.color, count(*) as total, sum(case when tasks.status = 'done' then 1 else 0 end) as done, sum(case when tasks.status = 'failed' then 1 else 0 end) as failed")
            ->groupBy('projects.name', 'projects.color')->orderByDesc('total')->get();

        $tasksByAgent = Task::query()->join('agents', 'agents.id', '=', 'tasks.assignee_agent_id')
            ->where('tasks.organization_id', $org)->where('tasks.updated_at', '>=', $since)
            ->selectRaw("agents.name, sum(case when tasks.status = 'done' then 1 else 0 end) as done, sum(case when tasks.status in ('running','planning') then 1 else 0 end) as active, sum(case when tasks.status = 'failed' then 1 else 0 end) as failed, round(avg(extract(epoch from (tasks.completed_at - tasks.started_at)) / 60) filter (where tasks.status = 'done' and tasks.started_at is not null)) as avg_minutes")
            ->groupBy('agents.name')->orderByDesc('done')->get();

        $approvals = Approval::query()->where('organization_id', $org)->where('created_at', '>=', $since)
            ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        $agentTasksLastHour = Task::query()->where('organization_id', $org)->where('created_by_type', 'agent')->where('created_at', '>', now()->subHour())->count();

        return response()->json(['data' => [
            'period_days' => $days,
            'mcp' => [
                'status' => $presence->integrationStatus($org),
                'total_calls' => (clone $calls)->count(),
                'errors' => (clone $calls)->where('status', '>=', 400)->count(),
                'avg_duration_ms' => (int) round((float) (clone $calls)->avg('duration_ms')),
                'series' => $series,
                'by_tool' => $byTool,
            ],
            'agents' => ['replies' => $repliesByAgent, 'tasks' => $tasksByAgent],
            'projects' => $tasksByProject,
            'approvals' => $approvals,
            'commands' => Command::query()->where('organization_id', $org)->where('created_at', '>=', $since)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'limits' => [
                'kill_switch' => $killSwitch->isActive($org),
                'agent_tasks_last_hour' => $agentTasksLastHour,
                'agent_tasks_per_hour_max' => (int) config('sissa.max_agent_tasks_per_hour'),
                'delegation_depth_max' => ConversationService::MAX_DELEGATION_DEPTH,
                'delegation_fanout_max' => ConversationService::MAX_DELEGATION_FANOUT,
                'plan_steps_max' => Command::MAX_STEPS,
                'mcp_rate_per_minute' => 120,
                'running_tasks' => Task::query()->where('organization_id', $org)->where('status', 'running')->count(),
            ],
            'unavailable' => [
                'tokens' => 'O Claude Code não envia contagem de tokens ao servidor MCP.',
                'costs' => 'Modo 1 usa a sua assinatura; não há cobrança por chamada. Custos de API (Modo 3) não se aplicam: provedor pago desativado.',
                'max_quota' => 'A Anthropic não expõe por meio oficial a cota restante do plano Max. Consulte /usage no Claude Code.',
            ],
            'storage' => ['artifacts_bytes' => (int) DB::table('artifacts')->where('organization_id', $org)->sum('size')],
        ]]);
    }
}
