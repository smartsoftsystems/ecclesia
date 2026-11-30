<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Campaign;
use App\Models\Contribution;
use App\Models\Donor;
use App\Models\Group;
use App\Models\LeadershipPosition;
use App\Models\Member;
use App\Models\Pledge;
use App\Models\Project;
use App\Models\ProjectMilestone;
use App\Models\Transaction;
use Tests\TestCase;

class FinanceAndGivingTest extends TestCase
{
    public function test_group_treasurer_manages_group_books_but_not_parish_books(): void
    {
        $this->buildHierarchy();
        $group = Group::create(['unit_id' => $this->parishA->id, 'name' => 'Youth']);
        $member = Member::create(['unit_id' => $this->churchA1->id, 'first_name' => 'T', 'last_name' => 'Reasurer']);
        LeadershipPosition::create(['owner_type' => 'group', 'owner_id' => $group->id, 'member_id' => $member->id, 'role' => 'treasurer']);
        $groupAccount = Account::create(['owner_type' => 'group', 'owner_id' => $group->id, 'name' => 'Youth Kitty', 'type' => 'cash']);
        $parishAccount = $this->unitAccount($this->parishA);

        // A plain faithful account that holds the treasurer office.
        $user = $this->userWithRole($this->churchA1, 'member', ['member_id' => $member->id]);

        $results = $this->push($user, [
            $this->mutation('transactions', ['account_id' => $groupAccount->id, 'type' => 'income', 'amount' => 2000, 'txn_date' => '2026-11-10']),
            $this->mutation('transactions', ['account_id' => $parishAccount->id, 'type' => 'income', 'amount' => 2000, 'txn_date' => '2026-11-10']),
        ])->json('results');

        $this->assertSame('applied', $results[0]['status']);
        $this->assertSame('forbidden', $results[1]['status']);

        $pulled = $this->pullAll($user)['changes'];
        $this->assertArrayHasKey($groupAccount->id, $pulled['accounts']);
        $this->assertArrayNotHasKey($parishAccount->id, $pulled['accounts'] ?? []);
    }

    public function test_contributions_post_to_the_ledger_and_fulfil_pledges(): void
    {
        $this->buildHierarchy();
        $account = $this->unitAccount($this->parishA, 1000);
        $campaign = Campaign::create(['owner_type' => 'org_unit', 'owner_id' => $this->parishA->id, 'account_id' => $account->id, 'name' => 'Harambee', 'target_amount' => 10000]);
        $donor = Donor::create(['unit_id' => $this->parishA->id, 'name' => 'Kamau Family']);
        $pledge = Pledge::create(['campaign_id' => $campaign->id, 'donor_id' => $donor->id, 'amount' => 5000, 'pledge_date' => '2026-10-01']);
        $treasurer = $this->userWithRole($this->parishA, 'treasurer');

        $this->push($treasurer, [
            $this->mutation('contributions', ['campaign_id' => $campaign->id, 'donor_id' => $donor->id, 'pledge_id' => $pledge->id, 'amount' => 3000, 'contribution_date' => '2026-10-05', 'payment_method' => 'mpesa']),
            $this->mutation('contributions', ['campaign_id' => $campaign->id, 'donor_id' => $donor->id, 'pledge_id' => $pledge->id, 'amount' => 2000, 'contribution_date' => '2026-10-20', 'payment_method' => 'cash']),
        ])->assertOk();

        $this->assertSame(2, Transaction::where('type', 'income')->whereNotNull('contribution_id')->count());
        $this->assertEquals(6000, $account->fresh()->balance());
        $this->assertSame('fulfilled', $pledge->fresh()->status);
        $this->assertSame($this->parishA->id, Contribution::first()->unit_id);

        // Deleting a contribution reverses its ledger entry.
        $removed = Contribution::where('amount', 3000)->first();
        $removed->delete();
        $this->assertEquals(1000 + 2000, $account->fresh()->balance());
        $this->assertSoftDeleted('transactions', ['id' => $removed->transaction_id]);
        $this->assertSame('open', $pledge->fresh()->status);
    }

    public function test_consolidated_report_rolls_up_units_and_groups_and_respects_scope(): void
    {
        $this->buildHierarchy();
        $a = $this->unitAccount($this->churchA1);
        $b = $this->unitAccount($this->churchB1);
        $group = Group::create(['unit_id' => $this->parishA->id, 'name' => 'CWA']);
        $g = Account::create(['owner_type' => 'group', 'owner_id' => $group->id, 'name' => 'CWA', 'type' => 'cash']);
        $date = now()->toDateString();
        Transaction::create(['account_id' => $a->id, 'type' => 'income', 'amount' => 1000, 'txn_date' => $date]);
        Transaction::create(['account_id' => $b->id, 'type' => 'income', 'amount' => 500, 'txn_date' => $date]);
        Transaction::create(['account_id' => $g->id, 'type' => 'income', 'amount' => 300, 'txn_date' => $date]);
        Transaction::create(['account_id' => $a->id, 'type' => 'expense', 'amount' => 200, 'txn_date' => $date]);

        $bishopOffice = $this->userWithRole($this->diocese, 'treasurer');
        $report = $this->actingAs($bishopOffice, 'sanctum')->getJson('/api/reports/finance?unit_id='.$this->diocese->id)->assertOk()->json();

        $this->assertEquals(1800, $report['total']['income']);
        $this->assertEquals(200, $report['total']['expense']);
        $this->assertEquals(300, $report['total']['by_owner_type']['group']['income']);

        $parishOffice = $this->userWithRole($this->parishA, 'treasurer');
        $this->actingAs($parishOffice, 'sanctum')->getJson('/api/reports/finance?unit_id='.$this->diocese->id)->assertForbidden();
        $own = $this->actingAs($parishOffice, 'sanctum')->getJson('/api/reports/finance?unit_id='.$this->parishA->id)->assertOk()->json();
        $this->assertEquals(1300, $own['total']['income'], 'parish B income is excluded');
    }

    public function test_project_progress_follows_weighted_milestones(): void
    {
        $this->buildHierarchy();
        $p = Project::create(['owner_type' => 'org_unit', 'owner_id' => $this->parishA->id, 'name' => 'Hall']);
        ProjectMilestone::create(['project_id' => $p->id, 'title' => 'Foundation', 'weight' => 1, 'status' => 'done']);
        $m2 = ProjectMilestone::create(['project_id' => $p->id, 'title' => 'Walls', 'weight' => 3, 'status' => 'pending']);
        $this->assertSame(25, $p->fresh()->progress);

        $m2->update(['status' => 'done']);
        $this->assertSame(100, $p->fresh()->progress);
        $this->assertNotNull($m2->fresh()->completed_on);
    }
}
