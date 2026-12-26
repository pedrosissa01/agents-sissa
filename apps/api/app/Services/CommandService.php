<?php

namespace App\Services;

use App\Enums\ApprovalStatus;
use App\Enums\TaskStatus;
use App\Events\CommandChanged;
use App\Models\Agent;
use App\Models\Approval;
use App\Models\Command;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Models\Workflow;
use App\Support\Actor;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Orquestração: comandos ao Atlas, planos (etapas = tarefas com dependências),
 * execução de workflows, checkpoints humanos, paralelismo, tentativas e timeout.
 */
class CommandService
{
    public function __construct(
        private readonly TaskService $tasks,
        private readonly ActivityLogger $activity,
    ) {}

    public function create(Project $project, User $user, string $title, string $request, int $maxParallel = 3): Command
    {
        $command = Command::query()->create([
            'organization_id' => $project->organization_id,
            'project_id' => $project->getKey(),
            'requested_by' => $user->getKey(),
            'title' => $title,
            'request' => $request,
            'max_parallel' => $maxParallel,
        ]);
        $this->activity->byUser($user, 'command.created', $command, ['title' => $title], $project->organization_id);
        CommandChanged::dispatch($command->organization_id, $command->getKey());

        return $command;
    }

    /**
     * Aplica um plano: cada etapa vira uma tarefa do projeto; depends_on vira dependência.
     *
     * @param  array<int, array<string, mixed>>  $steps
     */
    public function applyPlan(Command $command, array $steps, Actor $actor, ?string $summary = null): Command
    {
        return DB::transaction(function () use ($command, $steps, $actor, $summary) {
            $command = Command::query()->lockForUpdate()->findOrFail($command->getKey());
            if ($command->status !== 'awaiting_plan') {
                throw ValidationException::withMessages(['command' => 'Este comando já possui um plano.']);
            }

            $project = Project::query()->findOrFail($command->project_id);
            $this->validatePlan($project, $steps);

            $created = [];
            foreach ($steps as $i => $step) {
                $agentId = ! empty($step['agent']) ? Agent::query()->where('organization_id', $project->organization_id)->where('slug', $step['agent'])->value('id') : null;
                $checkpoint = (bool) ($step['requires_approval'] ?? false);
                $created[$step['key']] = $this->tasks->create($project, [
                    'command_id' => $command->getKey(),
                    'step_key' => $step['key'],
                    'kind' => $checkpoint ? 'checkpoint' : 'work',
                    'title' => $step['title'],
                    'description' => $this->describe($step),
                    'status' => TaskStatus::Pending,
                    'priority' => 'medium',
                    'assignee_agent_id' => $checkpoint ? null : $agentId,
                    'acceptance_criteria' => array_map(fn ($t) => ['text' => (string) $t, 'done' => false], $step['acceptance_criteria'] ?? []),
                    'timeout_minutes' => $step['timeout_minutes'] ?? null,
                    'max_attempts' => max(1, min(5, (int) ($step['max_attempts'] ?? 1))),
                    'position' => $i,
                ], $actor);
            }

            foreach ($steps as $step) {
                foreach ($step['depends_on'] ?? [] as $dep) {
                    $this->tasks->addDependency($created[$step['key']], $created[$dep], $actor);
                }
            }

            $command->update(['status' => 'running', 'planned_at' => now(), 'plan_summary' => $summary]);
            $this->activity->log('command.planned', $command->organization_id, $actor->type, $actor->id, $command, ['steps' => count($steps)]);
            DB::afterCommit(fn () => $this->refresh($command));

            return $command;
        });
    }

    public function runWorkflow(Workflow $workflow, Project $project, User $user, ?string $note = null): Command
    {
        return DB::transaction(function () use ($workflow, $project, $user, $note) {
            $command = $this->create($project, $user, $workflow->name, trim(($workflow->description ?? '')."\n\n".($note ?? '')) ?: $workflow->name, $workflow->max_parallel);
            $command->update(['workflow_id' => $workflow->getKey(), 'workflow_version' => $workflow->version]);

            return $this->applyPlan($command, $workflow->steps, Actor::user($user), "Workflow \"{$workflow->name}\" v{$workflow->version}");
        });
    }

    /** Recalcula status do comando e libera checkpoints cujas dependências terminaram. */
    public function refresh(Command $command): void
    {
        $command = $command->fresh() ?? $command;
        if (in_array($command->status, ['awaiting_plan', 'completed', 'cancelled'], true)) {
            return;
        }

        DB::transaction(function () use ($command) {
            // Trava o comando: refreshes concorrentes não duplicam aprovações de checkpoint.
            Command::query()->lockForUpdate()->find($command->getKey());
            $this->releaseCheckpoints($command);
        });

        $steps = $command->steps()->get();
        $terminal = $steps->every(fn (Task $t) => $t->status->isTerminal());
        $anyFailed = $steps->contains(fn (Task $t) => $t->status === TaskStatus::Failed);
        $status = match (true) {
            $steps->isEmpty() => 'awaiting_plan',
            $terminal && $anyFailed => 'failed',
            $terminal => 'awaiting_report',
            default => 'running',
        };

        if ($status !== $command->status) {
            $command->update(['status' => $status]);
        }
        CommandChanged::dispatch($command->organization_id, $command->getKey());
    }

    /** Checkpoints com dependências concluídas recebem a aprovação humana do sistema. */
    private function releaseCheckpoints(Command $command): void
    {
        $steps = $command->steps()->with('dependencies')->get();

        foreach ($steps->where('kind', 'checkpoint')->where('status', TaskStatus::Pending) as $checkpoint) {
            $ready = $checkpoint->dependencies->every(fn (Task $d) => $d->status === TaskStatus::Done);
            // Apenas aprovações do próprio sistema contam como a aprovação do checkpoint.
            $hasApproval = Approval::query()->where('task_id', $checkpoint->getKey())->where('requested_by_type', 'system')->whereIn('status', ['pending', 'approved'])->exists();
            if ($ready && ! $hasApproval) {
                app(ApprovalService::class)->request($command->organization_id, Actor::system(), [
                    'action' => 'other',
                    'title' => "Checkpoint: {$checkpoint->title}",
                    'justification' => "Etapa de aprovação humana do comando \"{$command->title}\". As etapas anteriores foram concluídas; revise os resultados antes de prosseguir.",
                    'project_id' => $command->project_id,
                    'task_id' => $checkpoint->getKey(),
                    'payload' => ['command_id' => $command->getKey(), 'step' => $checkpoint->step_key],
                    'expires_in_minutes' => 10080,
                ]);
            }
        }
    }

    public function complete(Command $command, string $report, Actor $actor): Command
    {
        abort_unless(in_array($command->status, ['awaiting_report', 'failed'], true), 409, 'O comando só pode ser consolidado quando todas as etapas estiverem encerradas.');
        $command->update(['status' => 'completed', 'report' => $report, 'completed_at' => now()]);
        $this->addUpdate($command, $actor, 'Relatório final publicado.');
        $this->activity->log('command.completed', $command->organization_id, $actor->type, $actor->id, $command, ['title' => $command->title]);

        return $command;
    }

    public function cancel(Command $command, User $user): Command
    {
        return DB::transaction(function () use ($command, $user) {
            foreach ($command->steps()->get() as $step) {
                if (! $step->status->isTerminal()) {
                    $this->tasks->update($step, ['status' => TaskStatus::Cancelled], Actor::user($user));
                }
            }
            Approval::query()->whereIn('task_id', $command->steps()->select('id'))->where('status', ApprovalStatus::Pending->value)
                ->update(['status' => ApprovalStatus::Rejected->value, 'resolution_note' => 'Comando cancelado.', 'resolved_by' => $user->getKey(), 'resolved_at' => now()]);
            $command->update(['status' => 'cancelled', 'completed_at' => now()]);
            $this->addUpdate($command, Actor::user($user), 'Comando cancelado.');

            return $command;
        });
    }

    public function addUpdate(Command $command, Actor $actor, string $body): void
    {
        $command->updates()->create(['author_type' => $actor->type, 'author_id' => $actor->id, 'body' => $body]);
        CommandChanged::dispatch($command->organization_id, $command->getKey());
    }

    /**
     * Valida limites, chaves, dependências (sem ciclos) e agentes vinculados ao projeto.
     *
     * @param  array<int, array<string, mixed>>  $steps
     */
    public function validatePlan(Project $project, array $steps): void
    {
        if ($steps === [] || count($steps) > Command::MAX_STEPS) {
            throw ValidationException::withMessages(['steps' => 'O plano precisa ter entre 1 e '.Command::MAX_STEPS.' etapas.']);
        }

        $keys = array_column($steps, 'key');
        if (count($keys) !== count(array_unique($keys)) || in_array(null, $keys, true)) {
            throw ValidationException::withMessages(['steps' => 'Cada etapa precisa de uma chave única.']);
        }

        $linked = $project->agents()->pluck('slug')->all();
        $graph = [];
        foreach ($steps as $step) {
            if (empty($step['title'])) {
                throw ValidationException::withMessages(['steps' => "A etapa \"{$step['key']}\" precisa de título."]);
            }
            $checkpoint = (bool) ($step['requires_approval'] ?? false);
            if (! $checkpoint && ! empty($step['agent']) && ! in_array($step['agent'], $linked, true)) {
                throw ValidationException::withMessages(['steps' => "O agente \"{$step['agent']}\" não está vinculado ao projeto {$project->name}. Vinculados: ".(implode(', ', $linked) ?: 'nenhum').'.']);
            }
            foreach ($step['depends_on'] ?? [] as $dep) {
                if (! in_array($dep, $keys, true)) {
                    throw ValidationException::withMessages(['steps' => "A etapa \"{$step['key']}\" depende de \"{$dep}\", que não existe."]);
                }
            }
            $graph[$step['key']] = $step['depends_on'] ?? [];
        }

        // Detecção de ciclo (DFS com cores).
        $state = [];
        $visit = function (string $node) use (&$visit, &$state, $graph): void {
            if (($state[$node] ?? 0) === 1) {
                throw ValidationException::withMessages(['steps' => 'O plano contém dependências circulares.']);
            }
            if (($state[$node] ?? 0) === 2) {
                return;
            }
            $state[$node] = 1;
            foreach ($graph[$node] as $next) {
                $visit($next);
            }
            $state[$node] = 2;
        };
        foreach (array_keys($graph) as $node) {
            $visit((string) $node);
        }
    }

    /** @param array<string, mixed> $step */
    private function describe(array $step): string
    {
        $parts = [trim((string) ($step['instructions'] ?? ''))];
        if (! empty($step['expected_output'])) {
            $parts[] = "**Resultado esperado:** {$step['expected_output']}";
        }
        if (! empty($step['requires_approval'])) {
            $parts[] = '_Etapa de aprovação humana: liberada quando as dependências forem concluídas._';
        }

        return trim(implode("\n\n", array_filter($parts)));
    }
}
