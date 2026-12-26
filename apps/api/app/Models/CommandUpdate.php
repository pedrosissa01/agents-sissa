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
 * @property string $command_id
 * @property ActorType $author_type
 * @property string|null $author_id
 * @property string $body
 * @property Carbon|null $created_at
 */
#[Fillable(['command_id', 'author_type', 'author_id', 'body'])]
class CommandUpdate extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['author_type' => ActorType::class, 'created_at' => 'datetime'];
    }

    /** @return BelongsTo<Agent, $this> */
    public function authorAgent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'author_id')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function authorUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
