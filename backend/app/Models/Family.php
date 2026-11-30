<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Family extends Model
{
    use Syncable;

    protected function unitParents(): array
    {
        return ['scc_id' => Scc::class];
    }

    public static function rules(?Model $existing = null): array
    {
        return [
            'unit_id' => 'required_without:scc_id|nullable|uuid|exists:org_units,id',
            'scc_id' => 'nullable|uuid|exists:sccs,id',
            'name' => 'required|string|max:150',
            'head_member_id' => 'nullable|uuid',
            'phone' => 'nullable|string|max:30',
            'address' => 'nullable|string|max:255',
            'marriage_status' => 'nullable|in:church,customary,civil,none',
            'notes' => 'nullable|string',
        ];
    }

    public function members(): HasMany
    {
        return $this->hasMany(Member::class);
    }
}
