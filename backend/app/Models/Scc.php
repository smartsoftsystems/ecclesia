<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Small Christian Community (Jumuiya). */
class Scc extends Model
{
    use Syncable;

    protected $casts = ['is_active' => 'boolean'];

    public static function rules(?Model $existing = null): array
    {
        return [
            'unit_id' => 'required|uuid|exists:org_units,id',
            'name' => 'required|string|max:150',
            'patron_saint' => 'nullable|string|max:120',
            'meeting_day' => 'nullable|string|max:30',
            'meeting_place' => 'nullable|string|max:150',
            'description' => 'nullable|string',
            'is_active' => 'boolean',
        ];
    }

    public function syncOwnerRef(): ?string
    {
        return 'scc:'.$this->id;
    }

    public function families(): HasMany
    {
        return $this->hasMany(Family::class);
    }

    public function members(): HasMany
    {
        return $this->hasMany(Member::class);
    }
}
