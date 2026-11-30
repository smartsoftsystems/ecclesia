<?php

namespace Tests\Feature;

use App\Models\RoleAssignment;
use App\Models\User;
use Tests\TestCase;

class UserAdminTest extends TestCase
{
    public function test_parish_admin_creates_staff_only_within_their_parish(): void
    {
        $this->buildHierarchy();
        $admin = $this->userWithRole($this->parishA, 'admin');
        $payload = ['name' => 'Clerk', 'email' => 'clerk@t.test', 'password' => 'secret123', 'role' => 'secretary'];

        $this->actingAs($admin, 'sanctum')->postJson('/api/users', $payload + ['unit_id' => $this->churchA1->id])->assertCreated();
        $this->actingAs($admin, 'sanctum')->postJson('/api/users', ['email' => 'x@t.test'] + $payload + ['unit_id' => $this->parishB->id])->assertForbidden();

        $listed = $this->actingAs($admin, 'sanctum')->getJson('/api/users?q=clerk')->assertOk()->json('data');
        $this->assertCount(1, $listed);
        $this->assertSame('secretary', $listed[0]['role_assignments'][0]['role']);
    }

    public function test_non_admins_cannot_assign_roles(): void
    {
        $this->buildHierarchy();
        $priest = $this->userWithRole($this->parishA, 'priest');
        $target = User::create(['name' => 'T', 'email' => 't@t.test', 'password' => 'secret123']);

        $this->actingAs($priest, 'sanctum')->postJson("/api/users/{$target->id}/roles", ['unit_id' => $this->parishA->id, 'role' => 'admin'])->assertForbidden();
        $this->assertSame(0, RoleAssignment::where('user_id', $target->id)->count());
    }

    public function test_admin_resets_password_and_revokes_sessions(): void
    {
        $this->buildHierarchy();
        $admin = $this->userWithRole($this->parishA, 'admin');
        $staff = $this->userWithRole($this->churchA1, 'secretary');
        $staff->createToken('phone');
        $outsider = $this->userWithRole($this->parishB, 'secretary');

        $this->actingAs($admin, 'sanctum')->putJson("/api/users/{$staff->id}/password", ['password' => 'NewPass123'])->assertNoContent();
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('NewPass123', $staff->fresh()->password));
        $this->assertSame(0, $staff->tokens()->count());
        $this->actingAs($admin, 'sanctum')->putJson("/api/users/{$outsider->id}/password", ['password' => 'NewPass123'])->assertForbidden();
    }
}
