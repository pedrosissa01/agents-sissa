<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['organization_id', 'key', 'value', 'updated_by'])]
class Setting extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return ['value' => 'array'];
    }
}
