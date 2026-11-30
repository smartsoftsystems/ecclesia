<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Model;

class FinanceCategory extends Model
{
    use Syncable;

    protected $casts = ['is_active' => 'boolean'];

    public static function rules(?Model $existing = null): array
    {
        return [
            'unit_id' => 'nullable|uuid|exists:org_units,id',
            'name' => 'required|string|max:100',
            'type' => 'required|in:income,expense',
            'code' => 'nullable|string|max:20',
            'is_active' => 'boolean',
        ];
    }
}
