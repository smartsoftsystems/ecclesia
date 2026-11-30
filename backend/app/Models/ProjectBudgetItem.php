<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Model;

class ProjectBudgetItem extends Model
{
    use Syncable;

    protected $casts = ['quantity' => 'decimal:2', 'unit_cost' => 'decimal:2'];

    protected $appends = ['amount'];

    protected function unitParents(): array
    {
        return ['project_id' => Project::class];
    }

    public static function rules(?Model $existing = null): array
    {
        return [
            'project_id' => 'required|uuid|exists:projects,id',
            'item' => 'required|string|max:150',
            'category' => 'nullable|string|max:60',
            'quantity' => 'required|numeric|min:0',
            'unit_cost' => 'required|numeric|min:0',
            'notes' => 'nullable|string|max:255',
        ];
    }

    public function getAmountAttribute(): float
    {
        return round((float) $this->quantity * (float) $this->unit_cost, 2);
    }

    public function syncOwnerRef(): ?string
    {
        return Project::withTrashed()->find($this->project_id)?->syncOwnerRef();
    }
}
