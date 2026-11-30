<?php

namespace Tests;

use App\Models\Account;
use App\Models\OrgUnit;
use App\Models\RoleAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Str;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected OrgUnit $diocese;

    protected OrgUnit $deanery;

    protected OrgUnit $parishA;

    protected OrgUnit $parishB;

    protected OrgUnit $churchA1;

    protected OrgUnit $churchB1;

    /** Diocese > Deanery > {Parish A > Church A1, Parish B > Church B1} */
    protected function buildHierarchy(): void
    {
        $this->diocese = OrgUnit::create(['name' => 'Diocese']);
        $this->deanery = OrgUnit::create(['name' => 'Deanery', 'parent_id' => $this->diocese->id]);
        $this->parishA = OrgUnit::create(['name' => 'Parish A', 'code' => 'PA', 'parent_id' => $this->deanery->id]);
        $this->parishB = OrgUnit::create(['name' => 'Parish B', 'code' => 'PB', 'parent_id' => $this->deanery->id]);
        $this->churchA1 = OrgUnit::create(['name' => 'Church A1', 'parent_id' => $this->parishA->id]);
        $this->churchB1 = OrgUnit::create(['name' => 'Church B1', 'parent_id' => $this->parishB->id]);
    }

    protected function userWithRole(?OrgUnit $unit, ?string $role, array $attrs = []): User
    {
        $user = User::create(['name' => 'U '.Str::random(4), 'email' => Str::random(8).'@t.test', 'password' => 'password'] + $attrs);
        if ($unit && $role) {
            RoleAssignment::create(['user_id' => $user->id, 'unit_id' => $unit->id, 'role' => $role]);
        }

        return $user;
    }

    protected function unitAccount(OrgUnit $unit, float $opening = 0): Account
    {
        return Account::create(['owner_type' => 'org_unit', 'owner_id' => $unit->id, 'name' => $unit->name.' Main', 'type' => 'bank', 'opening_balance' => $opening]);
    }

    protected function push(User $user, array $mutations, string $device = 'test-device')
    {
        return $this->actingAs($user, 'sanctum')->postJson('/api/sync/push', ['device_id' => $device, 'mutations' => $mutations]);
    }

    protected function mutation(string $entity, array $data, ?string $recordId = null, ?int $baseVersion = null, ?array $changed = null, string $op = 'upsert'): array
    {
        $recordId ??= (string) Str::uuid();

        return ['id' => (string) Str::uuid(), 'entity' => $entity, 'op' => $op, 'record_id' => $recordId,
            'data' => $data + ['id' => $recordId], 'base_version' => $baseVersion, 'changed' => $changed];
    }

    /** Pull everything and return [entity => [records]] plus tombstones. */
    protected function pullAll(User $user): array
    {
        $cursor = 0;
        $changes = [];
        $deleted = [];
        do {
            $res = $this->actingAs($user, 'sanctum')->getJson("/api/sync/pull?cursor=$cursor&limit=200")->assertOk()->json();
            foreach ($res['changes'] as $e => $rows) {
                foreach ($rows as $r) {
                    $changes[$e][$r['id']] = $r;
                }
            }
            foreach ($res['deleted'] as $e => $ids) {
                foreach ($ids as $id) {
                    $deleted[$e][] = $id;
                    unset($changes[$e][$id]);
                }
            }
            $cursor = $res['cursor'];
        } while ($res['has_more']);

        return ['changes' => $changes, 'deleted' => $deleted, 'cursor' => $cursor];
    }
}
