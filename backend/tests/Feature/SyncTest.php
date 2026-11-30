<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\Member;
use App\Models\SyncConflict;
use App\Models\Transaction;
use Tests\TestCase;

class SyncTest extends TestCase
{
    public function test_offline_created_record_is_applied_once_even_if_pushed_twice(): void
    {
        $this->buildHierarchy();
        $secretary = $this->userWithRole($this->parishA, 'secretary');
        $m = $this->mutation('members', ['unit_id' => $this->churchA1->id, 'first_name' => 'Agnes', 'last_name' => 'Wanjiru', 'gender' => 'female']);

        $first = $this->push($secretary, [$m])->assertOk()->json('results.0');
        $replay = $this->push($secretary, [$m])->assertOk()->json('results.0');

        $this->assertSame('applied', $first['status']);
        $this->assertSame($first, $replay);
        $this->assertSame(1, Member::count());
        $this->assertSame($m['record_id'], Member::first()->id, 'client-generated UUID is kept');
        $this->assertNotEmpty(Member::first()->member_no, 'server assigns a member number');
    }

    public function test_pull_is_scoped_to_the_users_units_but_includes_broadcasts_from_above(): void
    {
        $this->buildHierarchy();
        $memberA = Member::create(['unit_id' => $this->churchA1->id, 'first_name' => 'A', 'last_name' => 'One']);
        $memberB = Member::create(['unit_id' => $this->churchB1->id, 'first_name' => 'B', 'last_name' => 'Two']);
        $diocesan = Announcement::create(['unit_id' => $this->diocese->id, 'title' => 'Pastoral letter', 'body' => '...']);
        $parishBNotice = Announcement::create(['unit_id' => $this->parishB->id, 'title' => 'B only', 'body' => '...']);

        $secretaryA = $this->userWithRole($this->parishA, 'secretary');
        $data = $this->pullAll($secretaryA)['changes'];

        $this->assertArrayHasKey($memberA->id, $data['members']);
        $this->assertArrayNotHasKey($memberB->id, $data['members']);
        $this->assertArrayHasKey($diocesan->id, $data['announcements']);
        $this->assertArrayNotHasKey($parishBNotice->id, $data['announcements']);
        $this->assertArrayNotHasKey('transactions', $data);
    }

    public function test_pull_cursor_only_returns_new_changes_and_tombstones(): void
    {
        $this->buildHierarchy();
        $admin = $this->userWithRole($this->parishA, 'admin');
        $m = Member::create(['unit_id' => $this->churchA1->id, 'first_name' => 'X', 'last_name' => 'Y']);
        $cursor = $this->pullAll($admin)['cursor'];

        $m->delete();
        $res = $this->actingAs($admin, 'sanctum')->getJson("/api/sync/pull?cursor=$cursor")->json();

        $this->assertSame([$m->id], $res['deleted']['members']);
        $this->assertEmpty((array) $res['changes']);
    }

    public function test_concurrent_edits_to_different_fields_are_merged(): void
    {
        $this->buildHierarchy();
        $user = $this->userWithRole($this->parishA, 'secretary');
        $m = Member::create(['unit_id' => $this->churchA1->id, 'first_name' => 'Joseph', 'last_name' => 'Kamau']);
        $v = $m->version;

        // Device 1 changes phone, device 2 (offline, same base version) changes occupation.
        $this->push($user, [$this->mutation('members', $m->toSyncArray() + ['phone' => '0700111222'], $m->id, $v, ['phone'])], 'd1');
        $r = $this->push($user, [$this->mutation('members', $m->toSyncArray() + ['occupation' => 'Teacher'], $m->id, $v, ['occupation'])], 'd2')
            ->json('results.0');

        $this->assertSame('merged', $r['status']);
        $fresh = $m->fresh();
        $this->assertSame('0700111222', $fresh->phone, 'first device\'s edit was not overwritten');
        $this->assertSame('Teacher', $fresh->occupation);
        $this->assertSame(1, SyncConflict::where('resolution', 'merged')->count());
    }

    public function test_stale_edits_to_financial_records_are_rejected_not_merged(): void
    {
        $this->buildHierarchy();
        $treasurer = $this->userWithRole($this->parishA, 'treasurer');
        $account = $this->unitAccount($this->parishA);
        $t = Transaction::create(['account_id' => $account->id, 'type' => 'income', 'amount' => 1000, 'txn_date' => '2026-11-01']);
        $base = $t->version;

        $t->update(['amount' => 1500]); // someone else edits online
        $r = $this->push($treasurer, [$this->mutation('transactions', $t->toSyncArray() + ['amount' => 900], $t->id, $base, ['amount'])])
            ->json('results.0');

        $this->assertSame('conflict', $r['status']);
        $this->assertEquals(1500, $r['record']['amount']);
        $this->assertEquals(1500, $t->fresh()->amount);
        $this->assertSame(1, SyncConflict::where('resolution', 'rejected')->count());
    }

    public function test_unit_is_derived_from_parent_so_clients_cannot_misfile_records(): void
    {
        $this->buildHierarchy();
        $treasurerA = $this->userWithRole($this->parishA, 'treasurer');
        $accountB = $this->unitAccount($this->parishB);

        // Claims unit A but targets parish B's account.
        $r = $this->push($treasurerA, [$this->mutation('transactions', [
            'unit_id' => $this->parishA->id, 'account_id' => $accountB->id, 'type' => 'expense', 'amount' => 50, 'txn_date' => '2026-11-02',
        ])])->json('results.0');

        $this->assertSame('forbidden', $r['status']);
        $this->assertSame(0, Transaction::count());
    }

    public function test_validation_errors_are_reported_per_mutation(): void
    {
        $this->buildHierarchy();
        $user = $this->userWithRole($this->parishA, 'secretary');
        $good = $this->mutation('members', ['unit_id' => $this->parishA->id, 'first_name' => 'Ok', 'last_name' => 'Fine']);
        $bad = $this->mutation('members', ['unit_id' => $this->parishA->id, 'first_name' => '', 'last_name' => 'NoFirst']);

        $results = $this->push($user, [$good, $bad])->json('results');

        $this->assertSame('applied', $results[0]['status']);
        $this->assertSame('invalid', $results[1]['status']);
        $this->assertArrayHasKey('first_name', $results[1]['errors']);
    }

    public function test_access_hash_changes_when_roles_change(): void
    {
        $this->buildHierarchy();
        $user = $this->userWithRole($this->parishA, 'secretary');
        $before = $this->actingAs($user, 'sanctum')->getJson('/api/sync/pull')->json('access_hash');
        \App\Models\RoleAssignment::create(['user_id' => $user->id, 'unit_id' => $this->parishB->id, 'role' => 'secretary']);
        $user->forgetAccess();
        $after = $this->actingAs($user->fresh(), 'sanctum')->getJson('/api/sync/pull')->json('access_hash');

        $this->assertNotSame($before, $after);
    }
}
