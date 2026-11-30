<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A cause to give to: a project, harambee, appeal, tithe, thanksgiving... */
class Campaign extends Model
{
    use Syncable;

    protected $casts = ['target_amount' => 'decimal:2', 'start_date' => 'date:Y-m-d', 'end_date' => 'date:Y-m-d'];

    protected function unitParents(): array
    {
        return ['project_id' => Project::class];
    }

    public static function rules(?Model $existing = null): array
    {
        return [
            'owner_type' => 'nullable|in:org_unit,group,scc',
            'owner_id' => 'nullable|uuid|required_without:project_id',
            'project_id' => 'nullable|uuid|exists:projects,id',
            'account_id' => 'nullable|uuid|exists:accounts,id',
            'category_id' => 'nullable|uuid|exists:finance_categories,id',
            'name' => 'required|string|max:150',
            'type' => 'nullable|in:general,project,harambee,appeal,tithe,thanksgiving,offering',
            'description' => 'nullable|string',
            'target_amount' => 'nullable|numeric|min:0',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'status' => 'nullable|in:active,closed',
        ];
    }

    public function syncOwnerRef(): ?string
    {
        if ($this->project_id) {
            return Project::withTrashed()->find($this->project_id)?->syncOwnerRef();
        }

        return in_array($this->owner_type, ['group', 'scc'], true) ? $this->owner_type.':'.$this->owner_id : null;
    }

    public function contributions(): HasMany
    {
        return $this->hasMany(Contribution::class);
    }

    public function pledges(): HasMany
    {
        return $this->hasMany(Pledge::class);
    }
}
