<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Workflow reutilizável. Etapas: [{key, title, agent, instructions, depends_on[],
 * requires_approval, expected_output, timeout_minutes, max_attempts}].
 *
 * @property string $id
 * @property string $organization_id
 * @property string $name
 * @property string|null $description
 * @property array<int, array<string, mixed>> $steps
 * @property int $max_parallel
 * @property int $version
 * @property bool $is_system
 * @property Carbon|null $updated_at
 */
#[Fillable(['organization_id', 'name', 'description', 'steps', 'max_parallel', 'version', 'is_system', 'created_by'])]
class Workflow extends Model
{
    use HasUuids, SoftDeletes;

    protected $attributes = ['steps' => '[]', 'max_parallel' => 3, 'version' => 1, 'is_system' => false];

    protected function casts(): array
    {
        return ['steps' => 'array', 'max_parallel' => 'integer', 'version' => 'integer', 'is_system' => 'boolean'];
    }
}
