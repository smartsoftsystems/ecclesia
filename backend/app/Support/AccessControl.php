<?php

namespace App\Support;

use App\Models\LeadershipPosition;
use App\Models\OrgUnit;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Resolves what a user may see and change.
 *
 *  Unit roles   - a role assigned on a unit applies to that unit's whole
 *                 subtree (materialized path prefix match).
 *  Officials    - moderators/secretaries/treasurers of a group or SCC get
 *                 the abilities in church.official_abilities over records
 *                 whose owner_ref is that group/SCC.
 *  Broadcast    - announcements, events, readings, service types etc. owned
 *                 by an ancestor unit are visible to everyone below it.
 *  Self-service - faithful see bookings they requested ("user:{id}").
 */
class AccessControl
{
    /** @var Collection<int, array{unit: OrgUnit, role: string, abilities: array}> */
    private Collection $assignments;

    /** @var array<string, array> ownerRef => abilities */
    private array $officialRefs;

    private array $subtreeCache = [];

    public function __construct(private User $user)
    {
        $roles = config('church.roles');
        $this->assignments = $user->roleAssignments()->with('unit')->get()
            ->filter(fn ($a) => $a->unit)
            ->map(fn ($a) => ['unit' => $a->unit, 'role' => $a->role, 'abilities' => $roles[$a->role]['abilities'] ?? []])
            ->values();

        $this->officialRefs = [];
        if ($user->member_id) {
            $officialAbilities = config('church.official_abilities');
            LeadershipPosition::where('member_id', $user->member_id)->where('is_current', true)->get()
                ->each(function ($p) use ($officialAbilities) {
                    $ref = $p->owner_type.':'.$p->owner_id;
                    $this->officialRefs[$ref] = array_values(array_unique(array_merge(
                        $this->officialRefs[$ref] ?? [], $officialAbilities[$p->role] ?? []
                    )));
                });
        }
    }

    public function isSuperAdmin(): bool
    {
        return (bool) $this->user->is_super_admin;
    }

    public static function grants(array $abilities, string $required): bool
    {
        foreach ($abilities as $granted) {
            if (Str::is($granted, $required)) {
                return true;
            }
        }

        return false;
    }

    /** Unit ids (subtrees) where the user holds `$ability`. */
    public function unitsWith(string $ability): array
    {
        if ($this->isSuperAdmin()) {
            return OrgUnit::pluck('id')->all();
        }

        return $this->assignments
            ->filter(fn ($a) => self::grants($a['abilities'], $ability))
            ->flatMap(fn ($a) => $this->subtree($a['unit']))
            ->unique()->values()->all();
    }

    /** Every unit the user is attached to, plus subtrees and ancestors. */
    public function visibleUnitIds(): array
    {
        if ($this->isSuperAdmin()) {
            return OrgUnit::pluck('id')->all();
        }

        return $this->assignments
            ->flatMap(fn ($a) => array_merge($this->subtree($a['unit']), $a['unit']->ancestorIds()))
            ->unique()->values()->all();
    }

    public function memberUnitIds(): array
    {
        return $this->assignments->flatMap(fn ($a) => $this->subtree($a['unit']))->unique()->values()->all();
    }

    private function subtree(OrgUnit $unit): array
    {
        return $this->subtreeCache[$unit->id] ??= $unit->descendantIds();
    }

    /** Does the user hold `$ability` on `$unitId` (directly or via an ancestor)? */
    public function canOnUnit(string $ability, ?string $unitId): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }
        if (! $unitId) {
            return false; // only super admins manage global/root records
        }
        $unit = OrgUnit::withTrashed()->find($unitId);
        if (! $unit) {
            return false;
        }
        $lineage = $unit->ancestorIds();

        return $this->assignments->contains(
            fn ($a) => in_array($a['unit']->id, $lineage, true) && self::grants($a['abilities'], $ability)
        );
    }

    public function canViaOfficial(string $ability, ?string $ownerRef): bool
    {
        return $ownerRef !== null && isset($this->officialRefs[$ownerRef])
            && self::grants($this->officialRefs[$ownerRef], $ability);
    }

    /** Can the user write this record (as it would be saved)? */
    public function canWrite(Model $record): bool
    {
        $entity = $record->syncEntity();
        $module = config("church.entities.$entity.module");
        $ability = "$module.write";

        if ($this->canOnUnit($ability, $record->unit_id) || $this->canViaOfficial($ability, $record->syncOwnerRef())) {
            return true;
        }

        // Faithful self-service bookings: create and cancel their own requests.
        if ($entity === 'bookings' && in_array($record->unit_id, $this->visibleUnitIds(), true)) {
            $ownsIt = ! $record->exists || (int) $record->getOriginal('requested_by') === (int) $this->user->id;
            $requesterSafe = collect($record->getDirty())->keys()
                ->every(fn ($k) => in_array($k, ['requested_by', 'booking_no', 'version', 'updated_at', 'created_at', ...\App\Models\Booking::REQUESTER_FIELDS], true));
            $statusOk = $record->exists ? in_array($record->status, ['pending', 'cancelled'], true) : $record->status === 'pending';

            return $ownsIt && $requesterSafe && $statusOk && $this->assignments->isNotEmpty();
        }

        return false;
    }

    public function canRead(Model $record): bool
    {
        $entity = $record->syncEntity();
        $cfg = config("church.entities.$entity");
        $ability = $cfg['module'].'.read';

        if ($this->canOnUnit($ability, $record->unit_id) || $this->canViaOfficial($ability, $record->syncOwnerRef())) {
            return true;
        }
        if (($cfg['broadcast'] ?? false) && ($record->unit_id === null || in_array($record->unit_id, $this->visibleUnitIds(), true))) {
            return true;
        }
        if (($cfg['public'] ?? false) && in_array($record->unit_id, $this->visibleUnitIds(), true)) {
            return true;
        }

        return $record->syncOwnerRef() === 'user:'.$this->user->id;
    }

    /**
     * Constrain a query on `sync_changes` (or any table with entity/unit_id/
     * owner_ref columns) to what the user may read.
     */
    public function constrainChanges(Builder|\Illuminate\Database\Eloquent\Builder $query): void
    {
        if ($this->isSuperAdmin()) {
            return;
        }
        $entities = config('church.entities');
        $byModule = collect($entities)->groupBy('module', true)->map(fn ($e) => $e->keys()->all());
        $broadcast = collect($entities)->filter(fn ($e) => $e['broadcast'] ?? false)->keys()->all();
        $public = collect($entities)->filter(fn ($e) => $e['public'] ?? false)->keys()->all();
        $visible = $this->visibleUnitIds();

        $query->where(function ($q) use ($byModule, $broadcast, $public, $visible) {
            foreach ($byModule as $module => $names) {
                $units = $this->unitsWith("$module.read");
                if ($units) {
                    $q->orWhere(fn ($w) => $w->whereIn('entity', $names)->whereIn('unit_id', $units));
                }
            }
            $q->orWhere(fn ($w) => $w->whereIn('entity', $broadcast)
                ->where(fn ($u) => $u->whereIn('unit_id', $visible)->orWhereNull('unit_id')));
            // Public entities (groups, projects, campaigns...) are visible up and down the tree.
            $q->orWhere(fn ($w) => $w->whereIn('entity', $public)->whereIn('unit_id', $visible));
            $refs = array_merge(array_keys($this->officialRefs), ['user:'.$this->user->id]);
            $q->orWhereIn('owner_ref', $refs);
        });
    }

    /** Summary sent to the client so the UI can show/hide actions offline. */
    public function toArray(): array
    {
        return [
            'is_super_admin' => $this->isSuperAdmin(),
            'assignments' => $this->assignments->map(fn ($a) => [
                'unit_id' => $a['unit']->id, 'unit_name' => $a['unit']->name, 'unit_path' => $a['unit']->path,
                'role' => $a['role'], 'abilities' => $a['abilities'],
            ])->all(),
            'official_refs' => $this->officialRefs,
        ];
    }
}
