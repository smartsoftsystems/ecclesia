<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Model;

class Event extends Model
{
    use Syncable;

    protected $casts = ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'all_day' => 'boolean'];

    protected function unitParents(): array
    {
        return ['group_id' => Group::class];
    }

    public static function rules(?Model $existing = null): array
    {
        return [
            'unit_id' => 'required_without:group_id|nullable|uuid|exists:org_units,id',
            'group_id' => 'nullable|uuid|exists:groups,id',
            'title' => 'required|string|max:200',
            'description' => 'nullable|string',
            'type' => 'nullable|in:mass,meeting,retreat,fundraiser,activity,sacrament,feast,training',
            'location' => 'nullable|string|max:200',
            'starts_at' => 'required|date',
            'ends_at' => 'nullable|date|after_or_equal:starts_at',
            'all_day' => 'boolean',
            'recurrence' => 'nullable|in:none,weekly,monthly',
            'contact' => 'nullable|string|max:120',
            'status' => 'nullable|in:scheduled,cancelled,completed',
        ];
    }

    public function syncOwnerRef(): ?string
    {
        return $this->group_id ? 'group:'.$this->group_id : null;
    }
}
