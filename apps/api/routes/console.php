<?php

use App\Jobs\SyncAgentPresence;
use App\Models\ToolExecution;
use App\Services\ApprovalService;
use App\Services\TaskService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

// Métricas do Horizon para o painel de filas.
Schedule::command('horizon:snapshot')->everyFiveMinutes();

// Higiene: tokens Sanctum expirados.
Schedule::command('sanctum:prune-expired --hours=24')->daily();

// Presença real dos agentes (uso recente de tokens MCP) e devolução de reivindicações expiradas.
Schedule::job(new SyncAgentPresence)->everyMinute();

// Aprovações pendentes vencidas → expiradas.
Schedule::call(fn () => app(ApprovalService::class)->expireStale())->everyFiveMinutes()->name('approvals:expire');

// Etapas em execução além do timeout → falha controlada (com nova tentativa, se houver).
Schedule::call(fn () => app(TaskService::class)->enforceTimeouts())->everyMinute()->name('tasks:timeouts')->withoutOverlapping();

// Heartbeat do scheduler (monitorado em /api/system/status).
Schedule::call(fn () => Cache::forever('sissa:scheduler:heartbeat', now()->toIso8601String()))->everyMinute()->name('scheduler:heartbeat');

// Retenção: chamadas MCP (90 dias) e atividade de presença.
Schedule::call(fn () => ToolExecution::query()->where('created_at', '<', now()->subDays(90))->delete())->daily()->name('tool-executions:prune');
