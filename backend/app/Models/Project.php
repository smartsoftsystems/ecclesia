<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Project extends Model
{
    use Syncable;

    public const STATUSES = ['proposed', 'planning', 'approved', 'fundraising', 'in_progress', 'on_hold', 'completed', 'cancelled'];

    protected $casts = [
        'budget_amount' => 'decimal:2', 'funding_target' => 'decimal:2', 'progress' => 'integer',
        'planned_start' => 'date:Y-m-d', 'planned_end' => 'date:Y-m-d', 'actual_start' => 'date:Y-m-d', 'actual_end' => 'date:Y-m-d',
    ];

    public static function rules(?Model $existing = null): array
    {
        return [
            'owner_type' => 'required|in:org_unit,group,scc',
            'owner_id' => 'required|uuid',
            'code' => 'nullable|string|max:30',
            'name' => 'required|string|max:150',
            'description' => 'nullable|string',
            'category' => 'nullable|string|max:60',
            'status' => 'nullable|in:'.implode(',', self::STATUSES),
            'priority' => 'nullable|in:low,medium,high,critical',
            'planned_start' => 'nullable|date',
            'planned_end' => 'nullable|date|after_or_equal:planned_start',
            'actual_start' => 'nullable|date',
            'actual_end' => 'nullable|date',
            'budget_amount' => 'nullable|numeric|min:0',
            'funding_target' => 'nullable|numeric|min:0',
            'account_id' => 'nullable|uuid|exists:accounts,id',
            'manager_member_id' => 'nullable|uuid',
            'progress' => 'nullable|integer|between:0,100',
            'objectives' => 'nullable|string',
        ];
    }

    public function validateBusinessRules(): array
    {
        return $this->ownerModel() ? [] : ['owner_id' => ['The owner of this project does not exist.']];
    }

    public function budgetItems(): HasMany
    {
        return $this->hasMany(ProjectBudgetItem::class);
    }

    public function milestones(): HasMany
    {
        return $this->hasMany(ProjectMilestone::class);
    }

    public function fundingSources(): HasMany
    {
        return $this->hasMany(ProjectFundingSource::class);
    }

    public function campaigns(): HasMany
    {
        return $this->hasMany(Campaign::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    /** Recompute % complete from weighted milestones. */
    public function recalculateProgress(): void
    {
        $milestones = $this->milestones()->get();
        $total = $milestones->sum('weight');
        if ($total > 0) {
            $done = $milestones->where('status', 'done')->sum('weight');
            $this->progress = (int) round($done / $total * 100);
            if ($this->isDirty('progress')) {
                $this->save();
            }
        }
    }
}
