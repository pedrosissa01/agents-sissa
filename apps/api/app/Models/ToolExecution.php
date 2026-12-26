<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $organization_id
 * @property int|null $token_id
 * @property string|null $user_id
 * @property string $tool
 * @property string $method
 * @property string|null $agent_slug
 * @property int $status
 * @property int $duration_ms
 * @property Carbon|null $created_at
 */
#[Fillable(['organization_id', 'token_id', 'user_id', 'tool', 'method', 'agent_slug', 'status', 'duration_ms'])]
class ToolExecution extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['status' => 'integer', 'duration_ms' => 'integer', 'created_at' => 'datetime'];
    }
}
