<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * A node in the hierarchy: Diocese > Deanery > Parish > Church/Outstation.
 * `unit_id` mirrors `parent_id` so the generic scoping logic applies: you
 * need structure.write on the parent to create or edit a child.
 */
class OrgUnit extends Model
{
    use Syncable;

    protected $casts = ['is_active' => 'boolean', 'level' => 'integer', 'established_on' => 'date:Y-m-d'];

    protected static function booted(): void
    {
        static::saving(function (OrgUnit $unit) {
            $unit->id ??= (string) Str::uuid7();
            $unit->unit_id = $unit->parent_id;
            $parent = $unit->parent_id ? static::withTrashed()->find($unit->parent_id) : null;
            $unit->level = $parent ? $parent->level + 1 : 1;
            $oldPath = $unit->getOriginal('path');
            $unit->path = ($parent ? $parent->path : '/').$unit->id.'/';

            if ($unit->exists && $oldPath && $oldPath !== $unit->path) {
                // Re-root the subtree after a move.
                static::withTrashed()->where('path', 'like', $oldPath.'%')->where('id', '!=', $unit->id)
                    ->get()->each(function (OrgUnit $child) use ($oldPath, $unit) {
                        $child->path = $unit->path.substr($child->path, strlen($oldPath));
                        $child->saveQuietly();
                        SyncChange::record($child, false);
                    });
            }
        });
    }

    public function resolveUnitId(): void
    {
        $this->unit_id = $this->parent_id;
    }

    public static function rules(?Model $existing = null): array
    {
        return [
            'name' => 'required|string|max:150',
            'parent_id' => ['nullable', 'uuid', Rule::exists('org_units', 'id')->whereNull('deleted_at')],
            'code' => 'nullable|string|max:30',
            'patron_saint' => 'nullable|string|max:120',
            'address' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:30',
            'email' => 'nullable|email|max:120',
            'established_on' => 'nullable|date',
            'is_active' => 'boolean',
        ];
    }

    public function validateBusinessRules(): array
    {
        $errors = [];
        $max = max(array_keys(config('church.levels')));
        $parent = $this->parent_id ? static::find($this->parent_id) : null;
        if (($parent ? $parent->level + 1 : 1) > $max) {
            $errors['parent_id'] = ["A unit cannot be created below level $max."];
        }
        if ($this->exists && $this->parent_id && str_contains(OrgUnit::find($this->parent_id)?->path ?? '', '/'.$this->id.'/')) {
            $errors['parent_id'] = ['A unit cannot be moved under its own descendant.'];
        }

        return $errors;
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(OrgUnit::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(OrgUnit::class, 'parent_id');
    }

    public function ancestorIds(): array
    {
        return array_values(array_filter(explode('/', $this->path)));
    }

    public function descendantIds(bool $includeSelf = true): array
    {
        return static::where('path', 'like', $this->path.'%')
            ->when(! $includeSelf, fn ($q) => $q->where('id', '!=', $this->id))
            ->pluck('id')->all();
    }
}
