<?php

namespace App\Services;

use App\Enums\TaskStatus;
use App\Events\TaskChanged;
use App\Models\Agent;
use App\Models\Command;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskComment;
use App\Support\Actor;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Regras de tarefas. Toda alteração relevante gera task_events (histórico) e
 * um evento em tempo real. Autorização de organização/projeto fica no chamador.
 */
class TaskService
{
    /** Profundidade máxima de subtarefas (prevenção de decomposição infinita por agentes). */
    public const MAX_SUBTASK_DEPTH = 3;

    private const TRACKED = ['title', 'description', 'status', 'priority', 'assignee_agent_id', 'due_at', 'progress', 'acceptance_criteria', 'parent_id', 'result'];

    public function __construct(private readonly ActivityLogger $activity) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, string>  $collaboratorIds
     */
    public function create(Project $project, array $data, Actor $actor, array $collaboratorIds = []): Task
    {
        return DB::transaction(function () use ($project, $data, $actor, $collaboratorIds) {
            if (! empty($data['parent_id'])) {
                $this->assertParent($project, (string) $data['parent_id']);
            }
            if (! empty($data['assignee_agent_id'])) {
                $this->assertAgentInProject($project, (string) $data['assignee_agent_id']);
            }

            // Numeração sequencial por projeto, sem corrida.
            $locked = Project::query()->lockForUpdate()->findOrFail($project->getKey());
            $locked->increment('task_counter');

            $task = Task::query()->create([
                ...$data,
                'organization_id' => $project->organization_id,
                'project_id' => $project->getKey(),
                'number' => $locked->task_counter,
                'created_by_type' => $actor->type,
                'created_by_id' => $actor->id,
            ]);

            if ($collaboratorIds !== []) {
                foreach ($collaboratorIds as $id) {
                    $this->assertAgentInProject($project, $id);
                }
                $task->collaborators()->sync($collaboratorIds);
            }

            $this->applyStatusSideEffects($task, null);
            $this->record($task, $actor, 'created', null, ['title' => $task->title]);
            $this->activity->log('task.created', $task->organization_id, $actor->type, $actor->id, $task, [
                'identifier' => $task->identifier(), 'title' => $task->title,
            ]);
            TaskChanged::dispatch($task->organization_id, $task->getKey(), 'created');

            return $task;
        });
    }

    /** @param array<string, mixed> $data */
    public function update(Task $task, array $data, Actor $actor): Task
    {
        return DB::transaction(function () use ($task, $data, $actor) {
            $task = Task::query()->lockForUpdate()->with('project')->findOrFail($task->getKey());
            $project = $task->project;

            if (array_key_exists('assignee_agent_id', $data) && $data['assignee_agent_id']) {
                $this->assertAgentInProject($project, (string) $data['assignee_agent_id']);
            }
            if (array_key_exists('parent_id', $data) && $data['parent_id']) {
                abort_if($data['parent_id'] === $task->getKey(), 422, 'Uma tarefa não pode ser subtarefa dela mesma.');
                $this->assertParent($project, (string) $data['parent_id'], $task->getKey());
            }
            if (isset($data['status'])) {
                $to = $data['status'] instanceof TaskStatus ? $data['status'] : TaskStatus::from($data['status']);
                $this->assertCanMoveTo($task, $to);
            }

            $previousStatus = $task->status;
            $before = $task->only(self::TRACKED);
            $task->fill($data);
            $dirty = array_intersect(array_keys($task->getDirty()), self::TRACKED);
            $task->save();

            foreach ($dirty as $field) {
                $this->record($task, $actor, $field, $this->plain($before[$field] ?? null), $this->plain($task->getAttribute($field)));
            }

            if ($task->status !== $previousStatus) {
                $this->applyStatusSideEffects($task, $previousStatus);
                $this->activity->log('task.status_changed', $task->organization_id, $actor->type, $actor->id, $task, [
                    'identifier' => $task->identifier(), 'from' => $previousStatus->value, 'to' => $task->status->value,
                ]);
            }

            if ($dirty !== []) {
                TaskChanged::dispatch($task->organization_id, $task->getKey(), 'updated');
                if ($task->command_id && in_array('status', $dirty, true)) {
                    $commandId = $task->command_id;
                    DB::afterCommit(function () use ($commandId) {
                        if ($command = Command::query()->find($commandId)) {
                            app(CommandService::class)->refresh($command);
                        }
                    });
                }
            }

            return $task;
        });
    }

    /**
     * Falha com tentativas controladas: volta para "pending" enquanto houver tentativas.
     */
    public function fail(Task $task, Actor $actor, string $reason): Task
    {
        return DB::transaction(function () use ($task, $actor, $reason) {
            $task = Task::query()->lockForUpdate()->findOrFail($task->getKey());
            $retry = $task->attempts < $task->max_attempts;
            $updated = $this->update($task, ['status' => $retry ? TaskStatus::Pending : TaskStatus::Failed], $actor);
            $this->comment($updated, $actor, ($retry ? "Tentativa {$task->attempts}/{$task->max_attempts} falhou — nova tentativa liberada. " : 'Falha definitiva: ').$reason, 'result');

            return $updated;
        });
    }

    /** Tarefas em execução além do timeout → falha (com nova tentativa, se houver). */
    public function enforceTimeouts(): int
    {
        $expired = Task::query()->where('status', TaskStatus::Running->value)->whereNotNull('timeout_minutes')
            ->whereNotNull('started_at')->get()
            ->filter(fn (Task $t) => $t->started_at->copy()->addMinutes((int) $t->timeout_minutes)->isPast());

        foreach ($expired as $task) {
            $this->fail($task, Actor::system(), "Tempo limite de {$task->timeout_minutes} min excedido.");
        }

        return $expired->count();
    }

    public function comment(Task $task, Actor $actor, string $body, string $kind = 'comment'): TaskComment
    {
        return DB::transaction(function () use ($task, $actor, $body, $kind) {
            $comment = $task->comments()->create([
                'author_type' => $actor->type,
                'author_id' => $actor->id,
                'body' => $body,
                'kind' => $kind,
            ]);
            $task->touch();
            TaskChanged::dispatch($task->organization_id, $task->getKey(), 'updated');

            return $comment;
        });
    }

    public function addDependency(Task $task, Task $dependsOn, Actor $actor): void
    {
        abort_if($task->organization_id !== $dependsOn->organization_id, 404);
        abort_if($task->getKey() === $dependsOn->getKey(), 422, 'Uma tarefa não pode depender dela mesma.');
        abort_if($this->reaches($dependsOn->getKey(), $task->getKey()), 422, 'Esta dependência criaria um ciclo.');

        DB::transaction(function () use ($task, $dependsOn, $actor) {
            $task->dependencies()->syncWithoutDetaching([$dependsOn->getKey()]);
            $this->record($task, $actor, 'dependency_added', null, ['task' => $dependsOn->identifier()]);
            TaskChanged::dispatch($task->organization_id, $task->getKey(), 'updated');
        });
    }

    public function removeDependency(Task $task, Task $dependsOn, Actor $actor): void
    {
        DB::transaction(function () use ($task, $dependsOn, $actor) {
            if ($task->dependencies()->detach($dependsOn->getKey()) > 0) {
                $this->record($task, $actor, 'dependency_removed', ['task' => $dependsOn->identifier()], null);
                TaskChanged::dispatch($task->organization_id, $task->getKey(), 'updated');
            }
        });
    }

    /** @return array<int, string> identificadores das dependências ainda não concluídas */
    public function openDependencies(Task $task): array
    {
        return $task->dependencies()->with('project')
            ->where('status', '!=', TaskStatus::Done->value)
            ->get()->map(fn (Task $t) => $t->identifier())->all();
    }

    // -----------------------------------------------------------------

    private function assertCanMoveTo(Task $task, TaskStatus $to): void
    {
        $starts = [TaskStatus::Running, TaskStatus::InReview, TaskStatus::Done];
        if (in_array($to, $starts, true) && ($open = $this->openDependencies($task)) !== []) {
            throw ValidationException::withMessages(['status' => 'Dependências não concluídas: '.implode(', ', $open).'.']);
        }
    }

    private function applyStatusSideEffects(Task $task, ?TaskStatus $previous): void
    {
        $changes = [];
        // started_at marca o início da tentativa atual (base do timeout).
        if ($task->status === TaskStatus::Running && ($task->started_at === null || $previous !== TaskStatus::Running)) {
            $changes['started_at'] = now();
        }
        if ($task->status->isTerminal() && $task->completed_at === null) {
            $changes['completed_at'] = now();
        }
        if (! $task->status->isTerminal() && $previous?->isTerminal()) {
            $changes['completed_at'] = null;
        }
        if ($task->status === TaskStatus::Done) {
            $changes['progress'] = 100;
        }
        if ($changes !== []) {
            $task->forceFill($changes)->saveQuietly();
        }
    }

    private function assertAgentInProject(Project $project, string $agentId): void
    {
        $linked = $project->agents()->whereKey($agentId)->exists();
        if (! $linked) {
            $name = Agent::query()->whereKey($agentId)->value('name') ?? 'O agente';
            throw ValidationException::withMessages(['assignee_agent_id' => "{$name} não está vinculado ao projeto {$project->name}."]);
        }
    }

    private function assertParent(Project $project, string $parentId, ?string $selfId = null): void
    {
        $parent = Task::query()->where('project_id', $project->getKey())->find($parentId);
        if (! $parent) {
            throw ValidationException::withMessages(['parent_id' => 'A tarefa-mãe precisa ser do mesmo projeto.']);
        }

        $depth = 1;
        for ($cursor = $parent; $cursor->parent_id; $cursor = Task::query()->findOrFail($cursor->parent_id)) {
            if ($cursor->parent_id === $selfId) {
                throw ValidationException::withMessages(['parent_id' => 'Isso criaria um ciclo de subtarefas.']);
            }
            $depth++;
        }
        if ($depth >= self::MAX_SUBTASK_DEPTH) {
            throw ValidationException::withMessages(['parent_id' => 'Limite de '.self::MAX_SUBTASK_DEPTH.' níveis de subtarefas.']);
        }
    }

    /** Há caminho de dependências de $from até $target? (detecção de ciclo) */
    private function reaches(string $from, string $target): bool
    {
        $seen = [];
        $queue = [$from];
        while ($queue !== []) {
            $id = array_shift($queue);
            if ($id === $target) {
                return true;
            }
            if (isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            foreach (DB::table('task_dependencies')->where('task_id', $id)->pluck('depends_on_id') as $next) {
                $queue[] = (string) $next;
            }
        }

        return false;
    }

    private function record(Task $task, Actor $actor, string $field, mixed $from, mixed $to): void
    {
        $task->events()->create(['actor_type' => $actor->type, 'actor_id' => $actor->id, 'field' => $field, 'from' => $from, 'to' => $to]);
    }

    private function plain(mixed $value): mixed
    {
        return match (true) {
            $value instanceof \BackedEnum => $value->value,
            $value instanceof \DateTimeInterface => $value->format(DATE_ATOM),
            default => $value,
        };
    }
}
