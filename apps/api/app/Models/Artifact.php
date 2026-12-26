<?php

namespace App\Models;

use App\Enums\ActorType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Arquivo produzido por agentes ou anexado por usuários. O binário fica no
 * disco "artifacts" (local ou compatível com S3); o caminho nunca vem do cliente.
 *
 * @property string $id
 * @property string $organization_id
 * @property string|null $project_id
 * @property string|null $task_id
 * @property string|null $conversation_id
 * @property string|null $message_id
 * @property string $name
 * @property string $mime_type
 * @property int $size
 * @property string $sha256
 * @property string $disk
 * @property string $path
 * @property ActorType $created_by_type
 * @property string|null $created_by_id
 * @property Carbon|null $created_at
 */
#[Fillable(['organization_id', 'project_id', 'task_id', 'conversation_id', 'message_id', 'name', 'mime_type', 'size', 'sha256', 'disk', 'path', 'created_by_type', 'created_by_id'])]
class Artifact extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return ['created_by_type' => ActorType::class, 'size' => 'integer'];
    }

    /** @return BelongsTo<Agent, $this> */
    public function creatorAgent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'created_by_id')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function creatorUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }
}
