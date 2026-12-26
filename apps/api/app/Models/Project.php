<?php

namespace App\Models;

use App\Enums\ProjectStatus;
use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property string $id
 * @property string $organization_id
 * @property string $slug
 * @property string $key
 * @property int $task_counter
 * @property string $name
 * @property string|null $description
 * @property ProjectStatus $status
 * @property string|null $color
 * @property array<int, string> $stack
 * @property array<int, array{url: string, branch?: string|null}> $repositories
 * @property string|null $instructions
 * @property Carbon|null $updated_at
 */
#[Fillable(['organization_id', 'slug', 'key', 'name', 'description', 'status', 'color', 'stack', 'repositories', 'instructions'])]
class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    /** Espelha os defaults do banco (modelo recém-criado já os possui em memória). */
    protected $attributes = ['status' => 'active', 'stack' => '[]', 'repositories' => '[]'];

    protected function casts(): array
    {
        return [
            'status' => ProjectStatus::class,
            'stack' => 'array',
            'repositories' => 'array',
        ];
    }

    /** @return BelongsToMany<Agent, $this> */
    public function agents(): BelongsToMany
    {
        return $this->belongsToMany(Agent::class, 'project_agents')->withPivot('created_at');
    }

    /**
     * Chave curta e única por organização para identificadores de tarefa (ex.: CAS-12).
     * Nome composto → iniciais (Sissa Studio → SS); nome simples → 3 letras (Acme → ACM).
     */
    public static function generateKey(string $organizationId, string $name, ?string $ignoreId = null): string
    {
        $words = array_values(array_filter(preg_split('/\s+/', Str::ascii($name)) ?: [], fn ($w) => preg_match('/[A-Za-z]/', $w)));
        $base = count($words) > 1
            ? implode('', array_map(fn ($w) => preg_replace('/[^A-Za-z]/', '', $w)[0] ?? '', array_slice($words, 0, 3)))
            : substr(preg_replace('/[^A-Za-z]/', '', $words[0] ?? 'PRJ') ?: 'PRJ', 0, 3);
        $base = strtoupper($base ?: 'PRJ');

        $key = $base;
        for ($i = 2; static::withTrashed()->where('organization_id', $organizationId)->where('key', $key)
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists(); $i++) {
            $key = substr($base, 0, 4).$i;
        }

        return $key;
    }

    /** @param Builder<Project> $query */
    public function scopeForOrganization(Builder $query, string $organizationId): void
    {
        $query->where('organization_id', $organizationId);
    }
}
