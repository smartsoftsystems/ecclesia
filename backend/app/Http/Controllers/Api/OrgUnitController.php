<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\OrgUnit;
use App\Models\RoleAssignment;
use App\Models\UnitLevel;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OrgUnitController extends Controller
{
    /** Nested tree of the units the user can see. */
    public function tree(Request $request)
    {
        $visible = $request->user()->access()->visibleUnitIds();
        $units = OrgUnit::whereIn('id', $visible)->orderBy('name')->get(['id', 'parent_id', 'name', 'level', 'code', 'is_active']);
        $byParent = $units->groupBy(fn ($u) => $u->parent_id ?? 'root');
        $ids = $units->pluck('id')->flip();
        $build = function ($parentId) use (&$build, $byParent) {
            return ($byParent[$parentId] ?? collect())->map(fn ($u) => $u->toArray() + ['children' => $build($u->id)])->values();
        };
        // roots = units whose parent is not visible
        $roots = $units->filter(fn ($u) => ! $u->parent_id || ! isset($ids[$u->parent_id]));

        return $roots->map(fn ($u) => $u->toArray() + ['children' => $build($u->id)])->values();
    }

    public function updateLevel(Request $request, int $rank)
    {
        abort_unless($request->user()->is_super_admin, 403);
        $level = UnitLevel::findOrFail($rank);
        $level->update($request->validate(['label' => 'required|string|max:60']));

        return $level;
    }

    // --- user & role administration -------------------------------------

    public function users(Request $request)
    {
        $units = $request->user()->access()->unitsWith('structure.write');

        return User::whereHas('roleAssignments', fn ($q) => $q->whereIn('unit_id', $units))
            ->with(['roleAssignments.unit:id,name,level'])->orderBy('name')->paginate(50);
    }

    public function storeUser(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'email' => 'required|email|unique:users,email',
            'phone' => 'nullable|string|max:30|unique:users,phone',
            'password' => 'required|string|min:8',
            'member_id' => 'nullable|uuid|exists:members,id',
            'unit_id' => 'required|uuid|exists:org_units,id',
            'role' => ['required', Rule::in(array_keys(config('church.roles')))],
        ]);
        $this->authorizeAssign($request, $data['unit_id']);
        $user = User::create($data + ['home_unit_id' => $data['unit_id']]);
        RoleAssignment::create(['user_id' => $user->id, 'unit_id' => $data['unit_id'], 'role' => $data['role']]);

        return response()->json($user->load('roleAssignments'), 201);
    }

    public function assignRole(Request $request, User $user)
    {
        $data = $request->validate([
            'unit_id' => 'required|uuid|exists:org_units,id',
            'role' => ['required', Rule::in(array_keys(config('church.roles')))],
        ]);
        $this->authorizeAssign($request, $data['unit_id']);

        return RoleAssignment::firstOrCreate(['user_id' => $user->id] + $data);
    }

    public function revokeRole(Request $request, RoleAssignment $assignment)
    {
        $this->authorizeAssign($request, $assignment->unit_id);
        $assignment->delete();

        return response()->noContent();
    }

    private function authorizeAssign(Request $request, string $unitId): void
    {
        // Only admins of the unit (or an ancestor) manage its users.
        if (! $request->user()->access()->canOnUnit('users.manage', $unitId)) {
            throw new AuthorizationException('Only administrators can manage users for this unit.');
        }
    }
}
