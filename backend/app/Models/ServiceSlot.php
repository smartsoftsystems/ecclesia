<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Model;

class ServiceSlot extends Model
{
    use Syncable;

    protected $casts = ['date' => 'date:Y-m-d', 'is_open' => 'boolean', 'capacity' => 'integer'];

    public static function rules(?Model $existing = null): array
    {
        return [
            'unit_id' => 'required|uuid|exists:org_units,id',
            'service_type_id' => 'nullable|uuid|exists:service_types,id',
            'officiant' => 'nullable|string|max:120',
            'date' => 'required|date',
            'start_time' => 'required|date_format:H:i',
            'end_time' => 'required|date_format:H:i|after:start_time',
            'capacity' => 'nullable|integer|between:1,500',
            'location' => 'nullable|string|max:150',
            'is_open' => 'boolean',
        ];
    }

    public function bookedCount(?string $exceptBookingId = null): int
    {
        return Booking::where('slot_id', $this->id)->whereNotIn('status', ['declined', 'cancelled'])
            ->when($exceptBookingId, fn ($q) => $q->where('id', '!=', $exceptBookingId))->count();
    }
}
