<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Model;

class ProjectFundingSource extends Model
{
    use Syncable;

    protected $casts = ['amount_committed' => 'decimal:2', 'amount_received' => 'decimal:2', 'expected_on' => 'date:Y-m-d'];

    protected function unitParents(): array
    {
        return ['project_id' => Project::class];
    }

    public static function rules(?Model $existing = null): array
    {
        return [
            'project_id' => 'required|uuid|exists:projects,id',
            'source_name' => 'required|string|max:150',
            'source_type' => 'required|in:internal,grant,donor,fundraiser,loan,other',
            'amount_committed' => 'required|numeric|min:0',
            'amount_received' => 'nullable|numeric|min:0',
            'expected_on' => 'nullable|date',
            'notes' => 'nullable|string|max:255',
        ];
    }

    public function syncOwnerRef(): ?string
    {
        return Project::withTrashed()->find($this->project_id)?->syncOwnerRef();
    }
}
