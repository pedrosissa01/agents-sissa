<?php

namespace App\Enums;

enum TaskStatus: string
{
    case Backlog = 'backlog';
    case Pending = 'pending';
    case Planning = 'planning';
    case Running = 'running';
    case Blocked = 'blocked';
    case AwaitingApproval = 'awaiting_approval';
    case InReview = 'in_review';
    case Done = 'done';
    case Failed = 'failed';
    case Cancelled = 'cancelled';

    public function isTerminal(): bool
    {
        return in_array($this, [self::Done, self::Failed, self::Cancelled], true);
    }

    /**
     * Status que um agente (via MCP) pode definir. "done" é sempre decisão humana (revisão).
     *
     * @return array<int, string>
     */
    public static function agentSettable(): array
    {
        // "running" só via claim (conta tentativas e respeita o paralelismo).
        return ['planning', 'blocked', 'in_review', 'failed'];
    }

    /** Status a partir dos quais um agente pode alterar a tarefa (trabalho em andamento). */
    public function agentCanLeave(): bool
    {
        return in_array($this, [self::Planning, self::Running, self::Blocked], true);
    }

    /** Status a partir dos quais um agente pode assumir (claim) a tarefa. */
    public function agentCanClaim(): bool
    {
        return in_array($this, [self::Backlog, self::Pending, self::Planning, self::Blocked], true);
    }
}
