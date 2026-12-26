<?php

namespace App\Models;

use App\Enums\ActorType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $organization_id
 * @property string|null $project_id
 * @property string $folder
 * @property string $title
 * @property string $kind markdown|text|pdf
 * @property string $content
 * @property array<int, string> $tags
 * @property string|null $artifact_id
 * @property int $version
 * @property ActorType $created_by_type
 * @property string|null $created_by_id
 * @property ActorType|null $updated_by_type
 * @property string|null $updated_by_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['organization_id', 'project_id', 'folder', 'title', 'kind', 'content', 'tags', 'artifact_id', 'version', 'created_by_type', 'created_by_id', 'updated_by_type', 'updated_by_id'])]
class KnowledgeDocument extends Model
{
    use HasUuids, SoftDeletes;

    protected $attributes = ['folder' => '', 'kind' => 'markdown', 'tags' => '[]', 'version' => 1];

    protected $hidden = ['search', 'embedding'];

    protected function casts(): array
    {
        return [
            'tags' => 'array',
            'version' => 'integer',
            'created_by_type' => ActorType::class,
            'updated_by_type' => ActorType::class,
        ];
    }

    /** @param Builder<KnowledgeDocument> $query */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        if (! $term) {
            return;
        }
        $like = '%'.addcslashes($term, '%_\\').'%';
        $query->where(fn (Builder $q) => $q
            ->whereRaw("search @@ websearch_to_tsquery('portuguese', ?)", [$term])
            ->orWhere('title', 'ilike', $like))
            ->orderByRaw("ts_rank(search, websearch_to_tsquery('portuguese', ?)) desc", [$term]);
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class)->withTrashed();
    }

    /** @return HasMany<KnowledgeVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(KnowledgeVersion::class, 'document_id')->orderByDesc('version');
    }
}
