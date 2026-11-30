<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Member extends Model
{
    use Syncable;

    protected $casts = [
        'date_of_birth' => 'date:Y-m-d', 'baptism_date' => 'date:Y-m-d', 'first_communion_date' => 'date:Y-m-d',
        'confirmation_date' => 'date:Y-m-d', 'marriage_date' => 'date:Y-m-d',
    ];

    protected static function booted(): void
    {
        static::creating(function (Member $m) {
            if (! $m->member_no) {
                $unit = OrgUnit::find($m->unit_id);
                $prefix = strtoupper($unit?->code ?: 'M');
                $count = static::withTrashed()->where('unit_id', $m->unit_id)->count() + 1;
                $m->member_no = sprintf('%s-%05d', $prefix, $count);
            }
        });
    }

    protected function unitParents(): array
    {
        return ['family_id' => Family::class];
    }

    public static function rules(?Model $existing = null): array
    {
        return [
            'unit_id' => 'required_without:family_id|nullable|uuid|exists:org_units,id',
            'family_id' => 'nullable|uuid|exists:families,id',
            'scc_id' => 'nullable|uuid|exists:sccs,id',
            'member_no' => 'nullable|string|max:30',
            'first_name' => 'required|string|max:80',
            'middle_name' => 'nullable|string|max:80',
            'last_name' => 'required|string|max:80',
            'baptismal_name' => 'nullable|string|max:80',
            'gender' => 'nullable|in:male,female',
            'date_of_birth' => 'nullable|date|before_or_equal:today',
            'phone' => 'nullable|string|max:30',
            'email' => 'nullable|email|max:120',
            'national_id' => 'nullable|string|max:30',
            'occupation' => 'nullable|string|max:120',
            'marital_status' => 'nullable|in:single,married,widowed,separated,religious',
            'relationship_to_head' => 'nullable|in:head,spouse,child,relative,dependant,other',
            'baptism_date' => 'nullable|date',
            'baptism_place' => 'nullable|string|max:150',
            'first_communion_date' => 'nullable|date',
            'confirmation_date' => 'nullable|date',
            'marriage_date' => 'nullable|date',
            'status' => 'nullable|in:active,inactive,transferred,deceased',
            'notes' => 'nullable|string',
        ];
    }

    public function family(): BelongsTo
    {
        return $this->belongsTo(Family::class);
    }

    public function getFullNameAttribute(): string
    {
        return trim("{$this->first_name} {$this->last_name}");
    }
}
