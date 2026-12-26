<?php

namespace App\Models;

use App\Enums\ActorType;
use App\Enums\ApprovalAction;
use App\Enums\ApprovalStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $organization_id
 * @property string|null $project_id
 * @property string|null $task_id
 * @property string|null $conversation_id
 * @property ActorType $requested_by_type
 * @property string|null $requested_by_id
 * @property ApprovalAction $action
 * @property string $title
 * @property string $justification
 * @property array<int, string> $affected_resources
 * @property array<int, string> $risks
 * @property array<string, mixed> $payload
 * @property string $action_hash
 * @property ApprovalStatus $status
 * @property Carbon $expires_at
 * @property string|null $resolved_by
 * @property Carbon|null $resolved_at
 * @property string|null $resolution_note
 * @property Carbon|null $consumed_at
 * @property Carbon|null $created_at
 */
#[Fillable(['organization_id', 'project_id', 'task_id', 'conversation_id', 'requested_by_type', 'requested_by_id', 'action', 'title', 'justification', 'affected_resources', 'risks', 'payload', 'action_hash', 'status', 'expires_at', 'resolved_by', 'resolved_at', 'resolution_note', 'consumed_at'])]
class Approval extends Model
{
    use HasUuids;

    protected $attributes = ['status' => 'pending', 'affected_resources' => '[]', 'risks' => '[]', 'payload' => '{}'];

    protected function casts(): array
    {
        return [
            'requested_by_type' => ActorType::class,
            'action' => ApprovalAction::class,
            'status' => ApprovalStatus::class,
            'affected_resources' => 'array',
            'risks' => 'array',
            'payload' => 'array',
            'expires_at' => 'datetime',
            'resolved_at' => 'datetime',
            'consumed_at' => 'datetime',
        ];
    }

    /**
     * Hash canônico da operação: ação + projeto + payload com chaves ordenadas.
     *
     * @param  array<string, mixed>  $payload
     */
    public static function hashFor(string $action, ?string $projectId, array $payload): string
    {
        $canonical = static function (mixed $v) use (&$canonical): mixed {
            if (is_array($v)) {
                if (! array_is_list($v)) {
                    ksort($v);
                }

                return array_map($canonical, $v);
            }

            return $v;
        };

        return hash('sha256', json_encode([$action, $projectId, $canonical($payload)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    /** Status efetivo (pendentes vencidas são exibidas como expiradas). */
    public function effectiveStatus(): ApprovalStatus
    {
        return $this->status === ApprovalStatus::Pending && $this->expires_at->isPast() ? ApprovalStatus::Expired : $this->status;
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class)->withTrashed();
    }

    /** @return BelongsTo<Task, $this> */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    /** @return BelongsTo<Agent, $this> */
    public function requesterAgent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'requested_by_id')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }
}
