<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A request by a faithful for a service from the priest's office. */
class Booking extends Model
{
    use Syncable;

    public const STATUSES = ['pending', 'approved', 'rescheduled', 'declined', 'completed', 'cancelled'];

    /** Fields a faithful (self-service requester) may set. */
    public const REQUESTER_FIELDS = ['id', 'unit_id', 'service_type_id', 'slot_id', 'member_id', 'requester_name', 'phone', 'email',
        'preferred_date', 'preferred_time', 'details', 'status'];

    protected $casts = ['preferred_date' => 'date:Y-m-d', 'scheduled_at' => 'datetime', 'offering_amount' => 'decimal:2'];

    protected static function booted(): void
    {
        static::creating(function (Booking $b) {
            $b->booking_no ??= 'BK-'.now()->format('ymd').'-'.strtoupper(substr(str_replace('-', '', (string) $b->id), -5));
            $b->status ??= 'pending';
            if ($b->slot_id && ! $b->scheduled_at && ($slot = ServiceSlot::find($b->slot_id))) {
                $b->preferred_date ??= $slot->date;
                $b->preferred_time ??= substr($slot->start_time, 0, 5);
            }
        });
    }

    public static function rules(?Model $existing = null): array
    {
        return [
            'unit_id' => 'required|uuid|exists:org_units,id',
            'service_type_id' => 'required|uuid|exists:service_types,id',
            'slot_id' => 'nullable|uuid|exists:service_slots,id',
            'member_id' => 'nullable|uuid',
            'requester_name' => 'required|string|max:150',
            'phone' => 'nullable|string|max:30',
            'email' => 'nullable|email|max:120',
            'preferred_date' => 'nullable|date',
            'preferred_time' => 'nullable|date_format:H:i',
            'details' => 'nullable|string|max:2000',
            'status' => 'nullable|in:'.implode(',', self::STATUSES),
            'scheduled_at' => 'nullable|date',
            'officiant' => 'nullable|string|max:120',
            'offering_amount' => 'nullable|numeric|min:0',
            'office_notes' => 'nullable|string',
        ];
    }

    public function validateBusinessRules(): array
    {
        $errors = [];
        $type = ServiceType::find($this->service_type_id);
        if ($type && ! $type->is_active) {
            $errors['service_type_id'] = ['This service is not currently offered.'];
        }
        if (! $this->exists && $type && $type->lead_time_days && $this->preferred_date
            && $this->preferred_date->lt(now()->startOfDay()->addDays($type->lead_time_days))) {
            $errors['preferred_date'] = ["{$type->name} must be booked at least {$type->lead_time_days} days in advance."];
        }
        if ($this->slot_id && $this->isDirty('slot_id') && ! in_array($this->status, ['declined', 'cancelled'], true)) {
            $slot = ServiceSlot::find($this->slot_id);
            if (! $slot || ! $slot->is_open) {
                $errors['slot_id'] = ['This time slot is not available.'];
            } elseif ($slot->bookedCount($this->id) >= $slot->capacity) {
                $errors['slot_id'] = ['This time slot is fully booked. Please choose another.'];
            }
        }

        return $errors;
    }

    public function syncOwnerRef(): ?string
    {
        return $this->requested_by ? 'user:'.$this->requested_by : null;
    }

    public function serviceType(): BelongsTo
    {
        return $this->belongsTo(ServiceType::class);
    }
}
