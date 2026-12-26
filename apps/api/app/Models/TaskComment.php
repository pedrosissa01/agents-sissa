<?php

namespace App\Models;

use App\Enums\ActorType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $task_id
 * @property ActorType $author_type
 * @property string|null $author_id
 * @property string $body
 * @property string $kind
 * @property Carbon|null $created_at
 */
#[Fillable(['task_id', 'author_type', 'author_id', 'body', 'kind'])]
class TaskComment extends Model
{
    use HasUuids;

    protected $attributes = ['kind' => 'comment'];

    protected function casts(): array
    {
        return ['author_type' => ActorType::class];
    }

    /** @return BelongsTo<User, $this> */
    public function authorUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /** @return BelongsTo<Agent, $this> */
    public function authorAgent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'author_id')->withTrashed();
    }
}
