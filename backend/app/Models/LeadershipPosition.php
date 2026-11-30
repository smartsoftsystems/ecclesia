<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/** Moderator / Secretary / Treasurer ... of a group, SCC or unit council. */
class LeadershipPosition extends Model
{
    use Syncable;

    protected $casts = ['is_current' => 'boolean', 'start_date' => 'date:Y-m-d', 'end_date' => 'date:Y-m-d'];

    public static function rules(?Model $existing = null): array
    {
        return [
            'owner_type' => 'required|in:group,scc,org_unit',
            'owner_id' => 'required|uuid',
            'member_id' => 'required|uuid|exists:members,id',
            'role' => ['required', Rule::in(array_keys(config('church.official_roles')))],
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'is_current' => 'boolean',
        ];
    }

    public function validateBusinessRules(): array
    {
        if (! $this->ownerModel()) {
            return ['owner_id' => ['The selected group/SCC/unit does not exist.']];
        }
        if ($this->is_current ?? true) {
            $taken = static::where('owner_type', $this->owner_type)->where('owner_id', $this->owner_id)
                ->where('role', $this->role)->where('is_current', true)->where('id', '!=', $this->id)->exists();
            if ($taken) {
                return ['role' => ['This office is already held. End the current term first.']];
            }
        }

        return [];
    }
}
