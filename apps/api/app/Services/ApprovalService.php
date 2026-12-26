<?php

namespace App\Services;

use App\Enums\ActorType;
use App\Enums\ApprovalStatus;
use App\Enums\TaskStatus;
use App\Models\Approval;
use App\Models\OrganizationMember;
use App\Models\Task;
use App\Models\User;
use App\Notifications\ApprovalRequested;
use App\Support\Actor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Aprovações humanas para operações sensíveis. A aprovação vale para UMA
 * operação: o executor precisa apresentar o mesmo payload (hash) e ela é
 * consumida no uso.
 */
class ApprovalService
{
    public function __construct(
        private readonly ActivityLogger $activity,
        private readonly TaskService $tasks,
    ) {}

    /** @param array<string, mixed> $data */
    public function request(string $organizationId, Actor $actor, array $data): Approval
    {
        return DB::transaction(function () use ($organizationId, $actor, $data) {
            $approval = Approval::query()->create([
                'organization_id' => $organizationId,
                'project_id' => $data['project_id'] ?? null,
                'task_id' => $data['task_id'] ?? null,
                'conversation_id' => $data['conversation_id'] ?? null,
                'requested_by_type' => $actor->type,
                'requested_by_id' => $actor->id,
                'action' => $data['action'],
                'title' => $data['title'],
                'justification' => $data['justification'],
                'affected_resources' => $data['affected_resources'] ?? [],
                'risks' => $data['risks'] ?? [],
                'payload' => $data['payload'] ?? [],
                'action_hash' => Approval::hashFor($data['action'], $data['project_id'] ?? null, $data['payload'] ?? []),
                'expires_at' => now()->addMinutes((int) ($data['expires_in_minutes'] ?? 1440)),
            ]);

            if ($approval->task_id) {
                $task = Task::query()->findOrFail($approval->task_id);
                if (! $task->status->isTerminal()) {
                    $this->tasks->update($task, ['status' => TaskStatus::AwaitingApproval], $actor);
                }
            }

            $this->activity->log('approval.requested', $organizationId, $actor->type, $actor->id, $approval, ['title' => $approval->title, 'action' => $approval->action->value]);

            $admins = User::query()->whereIn('id', OrganizationMember::query()
                ->where('organization_id', $organizationId)->whereIn('role', ['owner', 'admin'])->select('user_id'))->get();
            DB::afterCommit(fn () => Notification::send($admins, new ApprovalRequested($approval, $actor->name ?? 'Um agente')));

            return $approval;
        });
    }

    public function resolve(Approval $approval, User $user, ApprovalStatus $decision, ?string $note): Approval
    {
        abort_unless(in_array($decision, [ApprovalStatus::Approved, ApprovalStatus::Rejected, ApprovalStatus::ChangesRequested], true), 422);

        return DB::transaction(function () use ($approval, $user, $decision, $note) {
            $approval = Approval::query()->lockForUpdate()->findOrFail($approval->getKey());
            abort_unless($approval->effectiveStatus() === ApprovalStatus::Pending, 409, 'Esta solicitação não está mais pendente.');

            $approval->update(['status' => $decision, 'resolved_by' => $user->getKey(), 'resolved_at' => now(), 'resolution_note' => $note]);

            if ($approval->task_id && ($task = Task::query()->find($approval->task_id)) && $task->status === TaskStatus::AwaitingApproval) {
                $next = match ($decision) {
                    // Checkpoint humano: aprovado = etapa concluída.
                    ApprovalStatus::Approved => $task->kind === 'checkpoint' ? TaskStatus::Done : TaskStatus::Pending,
                    ApprovalStatus::Rejected => $task->kind === 'checkpoint' ? TaskStatus::Failed : TaskStatus::Blocked,
                    // Checkpoint volta a "pending": o comando gera nova aprovação no próximo refresh.
                    default => $task->kind === 'checkpoint' ? TaskStatus::Pending : TaskStatus::Planning,
                };
                $this->tasks->update($task, ['status' => $next], Actor::user($user));
                $this->tasks->comment($task, Actor::user($user), "Aprovação \"{$approval->title}\": ".match ($decision) {
                    ApprovalStatus::Approved => 'aprovada',
                    ApprovalStatus::Rejected => 'rejeitada',
                    default => 'alterações solicitadas',
                }.($note ? " — {$note}" : '.'), 'system');
            }

            $this->activity->byUser($user, 'approval.'.$decision->value, $approval, ['title' => $approval->title], $approval->organization_id);

            return $approval;
        });
    }

    /**
     * Valida e consome a aprovação para a operação exata (mesmo payload).
     *
     * @param  array<string, mixed>  $payload
     */
    public function consume(Approval $approval, array $payload, Actor $actor): Approval
    {
        return DB::transaction(function () use ($approval, $payload, $actor) {
            $approval = Approval::query()->lockForUpdate()->findOrFail($approval->getKey());

            abort_unless($approval->status === ApprovalStatus::Approved, 409, 'Aprovação não está aprovada (status: '.$approval->effectiveStatus()->value.').');
            abort_if($approval->expires_at->isPast(), 409, 'Aprovação expirada.');
            abort_unless(
                hash_equals($approval->action_hash, Approval::hashFor($approval->action->value, $approval->project_id, $payload)),
                409,
                'O payload difere do que foi aprovado. Solicite nova aprovação.',
            );

            $approval->update(['status' => ApprovalStatus::Consumed, 'consumed_at' => now()]);
            $this->activity->log('approval.consumed', $approval->organization_id, $actor->type, $actor->id, $approval, ['title' => $approval->title]);

            return $approval;
        });
    }

    public function expireStale(): int
    {
        return Approval::query()
            ->where('status', ApprovalStatus::Pending->value)
            ->where('expires_at', '<', now())
            ->update(['status' => ApprovalStatus::Expired->value, 'updated_at' => now()]);
    }

    public function requesterName(Approval $approval): ?string
    {
        return $approval->requested_by_type === ActorType::Agent
            ? $approval->requesterAgent?->name
            : User::query()->whereKey($approval->requested_by_id)->value('name');
    }
}
