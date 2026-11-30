<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A church group (CWA, CMA, Youth, Choir...) at any hierarchy level. */
class Group extends Model
{
    use Syncable;

    protected $casts = ['is_active' => 'boolean', 'founded_on' => 'date:Y-m-d'];

    public static function rules(?Model $existing = null): array
    {
        return [
            'unit_id' => 'required|uuid|exists:org_units,id',
            'name' => 'required|string|max:150',
            'category' => 'nullable|string|max:60',
            'description' => 'nullable|string',
            'meeting_schedule' => 'nullable|string|max:150',
            'founded_on' => 'nullable|date',
            'is_active' => 'boolean',
        ];
    }

    public function syncOwnerRef(): ?string
    {
        return 'group:'.$this->id;
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(GroupMember::class);
    }
}
