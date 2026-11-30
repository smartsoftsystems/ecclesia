<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Model;

/** A service the priest's office offers: Mass intention, baptism, wedding... */
class ServiceType extends Model
{
    use Syncable;

    protected $casts = ['is_active' => 'boolean', 'requires_slot' => 'boolean', 'suggested_offering' => 'decimal:2'];

    public static function rules(?Model $existing = null): array
    {
        return [
            'unit_id' => 'required|uuid|exists:org_units,id',
            'name' => 'required|string|max:120',
            'code' => 'nullable|string|max:30',
            'description' => 'nullable|string',
            'requirements' => 'nullable|string',
            'duration_minutes' => 'nullable|integer|between:5,600',
            'suggested_offering' => 'nullable|numeric|min:0',
            'lead_time_days' => 'nullable|integer|min:0',
            'requires_slot' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}
