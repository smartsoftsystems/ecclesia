<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Model;

class ProjectMilestone extends Model
{
    use Syncable;

    protected $casts = ['due_date' => 'date:Y-m-d', 'completed_on' => 'date:Y-m-d', 'weight' => 'integer'];

    protected static function booted(): void
    {
        static::saving(function (ProjectMilestone $m) {
            if ($m->status === 'done' && ! $m->completed_on) {
                $m->completed_on = now()->toDateString();
            }
        });
        $recalc = fn (ProjectMilestone $m) => Project::find($m->project_id)?->recalculateProgress();
        static::saved($recalc);
        static::deleted($recalc);
    }

    protected function unitParents(): array
    {
        return ['project_id' => Project::class];
    }

    public static function rules(?Model $existing = null): array
    {
        return [
            'project_id' => 'required|uuid|exists:projects,id',
            'title' => 'required|string|max:150',
            'description' => 'nullable|string',
            'due_date' => 'nullable|date',
            'completed_on' => 'nullable|date',
            'status' => 'nullable|in:pending,in_progress,done,blocked',
            'weight' => 'nullable|integer|between:1,100',
            'responsible' => 'nullable|string|max:120',
        ];
    }

    public function syncOwnerRef(): ?string
    {
        return Project::withTrashed()->find($this->project_id)?->syncOwnerRef();
    }
}
