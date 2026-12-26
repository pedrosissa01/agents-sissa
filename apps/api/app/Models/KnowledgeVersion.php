<?php

namespace App\Models;

use App\Enums\ActorType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Versão imutável de um documento.
 *
 * @property string $id
 * @property string $document_id
 * @property int $version
 * @property string $title
 * @property string $content
 * @property string|null $summary
 * @property ActorType $created_by_type
 * @property string|null $created_by_id
 * @property Carbon|null $created_at
 */
#[Fillable(['document_id', 'version', 'title', 'content', 'summary', 'created_by_type', 'created_by_id'])]
class KnowledgeVersion extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['version' => 'integer', 'created_by_type' => ActorType::class, 'created_at' => 'datetime'];
    }
}
