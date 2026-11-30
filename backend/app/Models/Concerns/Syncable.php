<?php

namespace App\Models\Concerns;

use App\Models\Group;
use App\Models\OrgUnit;
use App\Models\Project;
use App\Models\Scc;
use App\Models\SyncChange;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Makes a model participate in offline sync.
 *
 *  - UUID primary keys, so devices can create records while offline.
 *  - `version` is bumped on every write (optimistic concurrency).
 *  - every write/delete is appended to `sync_changes` (the pull feed).
 *  - `unit_id` is derived from the parent record when possible, so a client
 *    cannot file a record under a unit it does not belong to.
 */
trait Syncable
{
    use HasUuids, SoftDeletes;

    /** Polymorphic owner_type => model class */
    public const OWNER_TYPES = [
        'org_unit' => OrgUnit::class,
        'group' => Group::class,
        'scc' => Scc::class,
        'project' => Project::class,
    ];

    public static function bootSyncable(): void
    {
        static::saving(function (Model $model) {
            $model->resolveUnitId();
            if (! $model->exists) {
                $model->version = 1;
            } elseif ($model->isDirty()) {
                $model->version = (int) $model->getOriginal('version') + 1;
            }
        });

        static::saved(fn (Model $model) => SyncChange::record($model, false));

        static::deleted(function (Model $model) {
            if (method_exists($model, 'isForceDeleting') && ! $model->isForceDeleting()) {
                $model->newQueryWithoutScopes()->whereKey($model->getKey())->increment('version');
                $model->version = (int) $model->version + 1;
            }
            SyncChange::record($model, true);
        });

        static::restored(fn (Model $model) => SyncChange::record($model, false));
    }

    public function initializeSyncable(): void
    {
        $this->mergeCasts([
            'version' => 'integer',
            'deleted_at' => 'datetime',
        ]);
        $this->guarded = array_unique(array_merge(
            $this->guarded === ['*'] ? [] : $this->guarded,
            ['version', 'created_at', 'updated_at', 'deleted_at']
        ));
    }

    public function syncEntity(): string
    {
        return $this->getTable();
    }

    /**
     * Parent foreign keys from which unit_id is inherited, e.g.
     *   ['project_id' => Project::class]
     */
    protected function unitParents(): array
    {
        return [];
    }

    public function resolveUnitId(): void
    {
        foreach ($this->unitParents() as $foreignKey => $class) {
            if ($this->{$foreignKey} && ($parent = $class::withTrashed()->find($this->{$foreignKey}))) {
                $this->unit_id = $parent->unit_id;

                return;
            }
        }

        if (array_key_exists('owner_type', $this->attributes) && $this->owner_id) {
            $owner = $this->ownerModel();
            if ($owner) {
                $this->unit_id = $owner instanceof OrgUnit ? $owner->id : $owner->unit_id;
            }
        }
    }

    public function ownerModel(): ?Model
    {
        $class = self::OWNER_TYPES[$this->owner_type ?? ''] ?? null;

        return $class && $this->owner_id ? $class::withTrashed()->find($this->owner_id) : null;
    }

    /**
     * A secondary visibility key. Group/SCC officials and booking requesters
     * receive records carrying their reference even without a unit role.
     */
    public function syncOwnerRef(): ?string
    {
        if (in_array($this->owner_type ?? null, ['group', 'scc'], true) && $this->owner_id) {
            return $this->owner_type.':'.$this->owner_id;
        }
        if (($this->owner_type ?? null) === 'project' && $this->owner_id) {
            return Project::withTrashed()->find($this->owner_id)?->syncOwnerRef();
        }

        return null;
    }

    /** Validation rules applied on create/update (API and sync push). */
    public static function rules(?Model $existing = null): array
    {
        return [];
    }

    /** Hook for business rules that need the DB (capacity checks etc.). */
    public function validateBusinessRules(): array
    {
        return [];
    }

    public function toSyncArray(): array
    {
        return $this->attributesToArray();
    }
}
