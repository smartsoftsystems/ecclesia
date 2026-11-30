<?php

namespace Database\Seeders;

use App\Models\Account;
use App\Models\Announcement;
use App\Models\Booking;
use App\Models\Campaign;
use App\Models\Contribution;
use App\Models\Donor;
use App\Models\Event;
use App\Models\Family;
use App\Models\FinanceCategory;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\LeadershipPosition;
use App\Models\LiturgicalDay;
use App\Models\Member;
use App\Models\OrgUnit;
use App\Models\Pledge;
use App\Models\Project;
use App\Models\ProjectBudgetItem;
use App\Models\ProjectFundingSource;
use App\Models\ProjectMilestone;
use App\Models\RoleAssignment;
use App\Models\Scc;
use App\Models\ServiceSlot;
use App\Models\ServiceType;
use App\Models\Transaction;
use App\Models\UnitLevel;
use App\Models\User;
use App\Services\LiturgicalCalendar;
use Illuminate\Database\Seeder;

/**
 * Demo diocese: 1 diocese > 2 deaneries > 4 parishes > 10 churches, with
 * SCCs, families, members, groups, books of account, projects, giving,
 * announcements, a liturgical calendar and bookings.
 *
 * All demo users have the password "password".
 */
class DatabaseSeeder extends Seeder
{
    private array $firstMale = ['John', 'Peter', 'Joseph', 'Paul', 'James', 'Stephen', 'Francis', 'Patrick', 'Anthony', 'Michael', 'David', 'Daniel'];

    private array $firstFemale = ['Mary', 'Grace', 'Agnes', 'Lucy', 'Margaret', 'Teresa', 'Catherine', 'Esther', 'Ruth', 'Jane', 'Monica', 'Cecilia'];

    private array $surnames = ['Kamau', 'Otieno', 'Wanjiru', 'Mutua', 'Achieng', 'Kiprono', 'Njoroge', 'Wekesa', 'Mwangi', 'Odhiambo', 'Chebet', 'Kariuki', 'Nyambura', 'Omondi', 'Muthoni', 'Barasa'];

    private array $saints = ['St. Jude', 'St. Anne', 'St. Kizito', 'St. Monica', 'St. Augustine', 'St. Cecilia', 'St. Joseph', 'St. Teresa', 'St. Francis', 'St. Charles Lwanga', 'St. Agnes', 'St. Peter'];

    private int $n = 0;

    public function run(): void
    {
        mt_srand(42);

        foreach (config('church.levels') as $rank => $l) {
            UnitLevel::updateOrCreate(['rank' => $rank], $l);
        }

        $cats = $this->categories();

        // ---- Hierarchy --------------------------------------------------
        $diocese = OrgUnit::create(['name' => 'Catholic Diocese of St. Mary', 'code' => 'DSM', 'patron_saint' => 'Our Lady of Assumption',
            'address' => 'Cathedral Road', 'phone' => '+254 700 000 001', 'email' => 'chancery@diocese.test']);
        $plan = [
            'Central Deanery' => ['Holy Family Cathedral Parish' => ['Holy Family Cathedral', 'St. Kizito Outstation', 'St. Anne Outstation'],
                'St. Joseph Parish' => ['St. Joseph Main Church', 'St. Cecilia Outstation']],
            'Northern Deanery' => ['St. Peter Claver Parish' => ['St. Peter Claver Church', 'St. Monica Outstation', 'St. Jude Outstation'],
                'Our Lady of Fatima Parish' => ['Our Lady of Fatima Church', 'St. Augustine Outstation']],
        ];

        $parishes = [];
        $churches = [];
        foreach ($plan as $deaneryName => $parishList) {
            $deanery = OrgUnit::create(['parent_id' => $diocese->id, 'name' => $deaneryName, 'code' => strtoupper(substr($deaneryName, 0, 3))]);
            foreach ($parishList as $parishName => $churchNames) {
                $parish = OrgUnit::create(['parent_id' => $deanery->id, 'name' => $parishName,
                    'code' => strtoupper(implode('', array_map(fn ($w) => $w[0], explode(' ', $parishName)))), 'phone' => '+254 711 '.mt_rand(100000, 999999)]);
                $parishes[] = $parish;
                foreach ($churchNames as $i => $churchName) {
                    $churches[] = OrgUnit::create(['parent_id' => $parish->id, 'name' => $churchName,
                        'code' => $parish->code.($i + 1)]);
                }
            }
        }

        // ---- Membership: SCCs, families, members --------------------------
        $allMembers = [];
        foreach ($churches as $church) {
            $sccCount = mt_rand(2, 3);
            for ($s = 0; $s < $sccCount; $s++) {
                $scc = Scc::create(['unit_id' => $church->id, 'name' => $this->saints[($this->n++) % count($this->saints)].' SCC',
                    'meeting_day' => ['Sunday', 'Wednesday', 'Thursday', 'Saturday'][mt_rand(0, 3)], 'meeting_place' => 'Rotational - members\' homes']);
                $account = Account::create(['owner_type' => 'scc', 'owner_id' => $scc->id, 'name' => "{$scc->name} Kitty", 'type' => 'cash', 'opening_balance' => mt_rand(5, 40) * 500]);
                for ($f = 0; $f < mt_rand(3, 5); $f++) {
                    $allMembers = array_merge($allMembers, $this->family($church, $scc));
                }
                $this->sccFinances($account, $cats);
            }
        }

        // ---- Groups at every level with officials ------------------------
        $groupDefs = [
            [$diocese, 'Diocesan Catholic Men Association (CMA)', 'CMA'],
            [$diocese, 'Diocesan Youth Council', 'Youth'],
        ];
        foreach ($plan as $deaneryName => $_) {
            $groupDefs[] = [OrgUnit::where('name', $deaneryName)->first(), "$deaneryName Catholic Women Association (CWA)", 'CWA'];
        }
        foreach ($parishes as $parish) {
            foreach ([['CWA', 'Catholic Women Association'], ['CMA', 'Catholic Men Association'], ['Youth', 'Catholic Youth'], ['Choir', 'Parish Choir'], ['PMC', 'Pontifical Missionary Childhood']] as [$cat, $name]) {
                $groupDefs[] = [$parish, "$name - {$parish->name}", $cat];
            }
        }
        $groups = [];
        foreach ($groupDefs as [$unit, $name, $category]) {
            $group = Group::create(['unit_id' => $unit->id, 'name' => $name, 'category' => $category,
                'meeting_schedule' => 'First Sunday of the month after 2nd Mass', 'founded_on' => '2005-0'.mt_rand(1, 9).'-15']);
            $groups[] = $group;
            $eligible = array_values(array_filter($allMembers, fn ($m) => str_starts_with(OrgUnit::find($m->unit_id)->path, $unit->path)
                && match ($category) { 'CWA' => $m->gender === 'female' && $m->relationship_to_head !== 'child',
                    'CMA' => $m->gender === 'male' && $m->relationship_to_head !== 'child',
                    'Youth', 'PMC' => $m->relationship_to_head === 'child', default => true }));
            shuffle($eligible);
            $picked = array_slice($eligible, 0, min(count($eligible), mt_rand(8, 15)));
            foreach ($picked as $m) {
                GroupMember::create(['group_id' => $group->id, 'member_id' => $m->id, 'joined_on' => now()->subMonths(mt_rand(1, 60))->toDateString()]);
            }
            foreach (array_slice(['moderator', 'secretary', 'treasurer'], 0, count($picked)) as $i => $role) {
                LeadershipPosition::create(['owner_type' => 'group', 'owner_id' => $group->id, 'member_id' => $picked[$i]->id,
                    'role' => $role, 'start_date' => now()->subYear()->startOfYear()->toDateString(), 'is_current' => true]);
            }
            $acct = Account::create(['owner_type' => 'group', 'owner_id' => $group->id, 'name' => "$name Account", 'type' => 'mobile_money', 'opening_balance' => mt_rand(10, 80) * 1000]);
            $this->groupFinances($acct, $cats);
        }

        // ---- Unit books ---------------------------------------------------
        $mainAccounts = [];
        Account::create(['owner_type' => 'org_unit', 'owner_id' => $diocese->id, 'name' => 'Diocesan Central Fund', 'type' => 'bank', 'bank_name' => 'Cooperative Bank', 'account_number' => '01100000001', 'opening_balance' => 2500000]);
        foreach ($parishes as $parish) {
            $bank = Account::create(['owner_type' => 'org_unit', 'owner_id' => $parish->id, 'name' => 'Parish Main Account', 'type' => 'bank', 'bank_name' => 'Equity Bank', 'account_number' => '0'.mt_rand(100000000, 999999999), 'opening_balance' => mt_rand(200, 800) * 1000]);
            $mainAccounts[$parish->id] = $bank;
            Account::create(['owner_type' => 'org_unit', 'owner_id' => $parish->id, 'name' => 'Parish M-Pesa Paybill', 'type' => 'mobile_money', 'opening_balance' => mt_rand(10, 60) * 1000]);
            $this->parishFinances($bank, $cats);
        }
        foreach ($churches as $church) {
            $acct = Account::create(['owner_type' => 'org_unit', 'owner_id' => $church->id, 'name' => 'Church Collections', 'type' => 'cash', 'opening_balance' => mt_rand(5, 50) * 1000]);
            $this->churchFinances($acct, $cats);
        }

        // ---- Projects, campaigns, donors & giving -------------------------
        $this->projects($parishes, $groups, $mainAccounts, $cats, $allMembers);

        // ---- Communications ----------------------------------------------
        $this->communications($diocese, $parishes, $groups);

        // ---- Pastoral calendar (current year, universal) -------------------
        foreach ((new LiturgicalCalendar)->generate((int) now()->year) as $day) {
            LiturgicalDay::create($day + ['unit_id' => null]);
        }
        $today = LiturgicalDay::whereDate('date', now()->toDateString())->first();
        $today?->update(['reflection' => 'Each day the Lord invites us to begin again. Let today\'s Word find a home in your heart and bear fruit in charity towards your neighbour.', 'reflection_author' => 'Parish Priest']);

        // ---- Bookings -----------------------------------------------------
        $this->bookings($parishes, $allMembers);

        // ---- Users ----------------------------------------------------------
        $this->users($diocese, $parishes, $groups, $allMembers);
    }

    private function categories(): array
    {
        $defs = [
            'income' => ['Sunday Offertory', 'Tithe', 'Thanksgiving', 'Harambee / Fundraising', 'Mass Intentions', 'Donations', 'Grants', 'Rental Income', 'Group Subscriptions', 'SCC Contributions'],
            'expense' => ['Clergy Support', 'Staff Salaries', 'Utilities', 'Repairs & Maintenance', 'Liturgical Supplies', 'Charity & Welfare', 'Diocesan Levy', 'Construction', 'Transport', 'Office & Stationery', 'Events & Hospitality'],
        ];
        $out = [];
        foreach ($defs as $type => $names) {
            foreach ($names as $name) {
                $out[$name] = FinanceCategory::create(['unit_id' => null, 'name' => $name, 'type' => $type]);
            }
        }

        return $out;
    }

    private function family(OrgUnit $church, Scc $scc): array
    {
        $surname = $this->surnames[mt_rand(0, count($this->surnames) - 1)];
        $family = Family::create(['scc_id' => $scc->id, 'name' => "$surname Family", 'phone' => '+254 7'.mt_rand(10, 99).' '.mt_rand(100000, 999999),
            'marriage_status' => ['church', 'church', 'customary', 'civil'][mt_rand(0, 3)], 'address' => 'Plot '.mt_rand(1, 400)]);
        $members = [];
        $head = $this->member($family, $scc, 'male', $surname, 'head', mt_rand(35, 65));
        $members[] = $head;
        $members[] = $this->member($family, $scc, 'female', $surname, 'spouse', mt_rand(30, 60));
        for ($c = 0; $c < mt_rand(1, 4); $c++) {
            $members[] = $this->member($family, $scc, mt_rand(0, 1) ? 'male' : 'female', $surname, 'child', mt_rand(3, 22));
        }
        $family->update(['head_member_id' => $head->id]);

        return $members;
    }

    private function member(Family $family, Scc $scc, string $gender, string $surname, string $rel, int $age): Member
    {
        $names = $gender === 'male' ? $this->firstMale : $this->firstFemale;
        $dob = now()->subYears($age)->subDays(mt_rand(0, 360));

        return Member::create([
            'family_id' => $family->id, 'scc_id' => $scc->id, 'first_name' => $names[mt_rand(0, count($names) - 1)], 'last_name' => $surname,
            'gender' => $gender, 'date_of_birth' => $dob->toDateString(), 'relationship_to_head' => $rel,
            'marital_status' => in_array($rel, ['head', 'spouse']) ? 'married' : 'single',
            'phone' => $age > 17 ? '+254 7'.mt_rand(10, 99).' '.mt_rand(100000, 999999) : null,
            'baptism_date' => $dob->addMonths(mt_rand(1, 12))->toDateString(), 'baptism_place' => $scc->unit_id ? OrgUnit::find($scc->unit_id)->name : null,
            'first_communion_date' => $age >= 10 ? $dob->addYears(9)->toDateString() : null,
            'confirmation_date' => $age >= 14 ? $dob->addYears(13)->toDateString() : null,
            'occupation' => $age > 22 ? ['Teacher', 'Farmer', 'Nurse', 'Business', 'Engineer', 'Driver', 'Accountant'][mt_rand(0, 6)] : 'Student',
            'status' => 'active',
        ]);
    }

    private function txn(Account $a, string $type, FinanceCategory $cat, float $amount, $date, string $desc, ?string $projectId = null): void
    {
        Transaction::create(['account_id' => $a->id, 'type' => $type, 'category_id' => $cat->id, 'amount' => $amount,
            'txn_date' => $date->toDateString(), 'description' => $desc, 'payment_method' => ['cash', 'mpesa', 'bank'][mt_rand(0, 2)], 'project_id' => $projectId]);
    }

    private function parishFinances(Account $a, array $c): void
    {
        for ($w = 26; $w >= 0; $w--) {
            $sunday = now()->startOfWeek()->subWeeks($w)->subDay();
            $this->txn($a, 'income', $c['Sunday Offertory'], mt_rand(25, 90) * 1000, $sunday, 'Sunday collections');
            if ($w % 2 === 0) {
                $this->txn($a, 'income', $c['Tithe'], mt_rand(15, 60) * 1000, $sunday, 'Tithe envelopes');
            }
        }
        for ($m = 5; $m >= 0; $m--) {
            $d = now()->startOfMonth()->subMonths($m)->addDays(27);
            $this->txn($a, 'expense', $c['Staff Salaries'], mt_rand(80, 140) * 1000, $d, 'Monthly payroll');
            $this->txn($a, 'expense', $c['Clergy Support'], mt_rand(40, 70) * 1000, $d, 'Priests\' upkeep');
            $this->txn($a, 'expense', $c['Utilities'], mt_rand(8, 25) * 1000, $d->copy()->subDays(10), 'Electricity & water');
            $this->txn($a, 'expense', $c['Diocesan Levy'], mt_rand(20, 40) * 1000, $d, 'Monthly diocesan levy');
            $this->txn($a, 'expense', $c['Liturgical Supplies'], mt_rand(3, 12) * 1000, $d->copy()->subDays(15), 'Hosts, wine & candles');
        }
    }

    private function churchFinances(Account $a, array $c): void
    {
        for ($w = 12; $w >= 0; $w--) {
            $this->txn($a, 'income', $c['Sunday Offertory'], mt_rand(3, 15) * 1000, now()->startOfWeek()->subWeeks($w)->subDay(), 'Outstation collection');
        }
        $this->txn($a, 'expense', $c['Repairs & Maintenance'], mt_rand(5, 20) * 1000, now()->subDays(mt_rand(5, 60)), 'Repairs to benches');
    }

    private function groupFinances(Account $a, array $c): void
    {
        for ($m = 5; $m >= 0; $m--) {
            $this->txn($a, 'income', $c['Group Subscriptions'], mt_rand(2, 10) * 1000, now()->startOfMonth()->subMonths($m)->addDays(3), 'Monthly subscriptions');
        }
        $this->txn($a, 'expense', $c['Charity & Welfare'], mt_rand(5, 20) * 1000, now()->subDays(mt_rand(10, 90)), 'Visit to the sick and needy');
        $this->txn($a, 'expense', $c['Events & Hospitality'], mt_rand(3, 12) * 1000, now()->subDays(mt_rand(10, 90)), 'Group meeting refreshments');
    }

    private function sccFinances(Account $a, array $c): void
    {
        for ($m = 3; $m >= 0; $m--) {
            $this->txn($a, 'income', $c['SCC Contributions'], mt_rand(1, 5) * 1000, now()->startOfMonth()->subMonths($m)->addDays(10), 'Weekly jumuiya contributions');
        }
        $this->txn($a, 'expense', $c['Charity & Welfare'], mt_rand(1, 4) * 1000, now()->subDays(mt_rand(5, 60)), 'Support to bereaved family');
    }

    private function projects(array $parishes, array $groups, array $mainAccounts, array $c, array $members): void
    {
        $cathedral = $parishes[0];
        $projAccount = Account::create(['owner_type' => 'org_unit', 'owner_id' => $cathedral->id, 'name' => 'Church Building Fund', 'type' => 'bank', 'bank_name' => 'KCB', 'account_number' => '1188776655', 'opening_balance' => 0]);
        $p = Project::create(['owner_type' => 'org_unit', 'owner_id' => $cathedral->id, 'code' => 'PRJ-001', 'name' => 'New Parish Hall Construction',
            'description' => 'A 600-seat multipurpose parish hall for catechesis, youth activities and community functions.', 'category' => 'construction',
            'status' => 'in_progress', 'priority' => 'high', 'planned_start' => now()->subMonths(8)->toDateString(), 'planned_end' => now()->addMonths(10)->toDateString(),
            'actual_start' => now()->subMonths(7)->toDateString(), 'budget_amount' => 0, 'funding_target' => 12500000, 'account_id' => $projAccount->id,
            'objectives' => "1. Provide space for catechesis\n2. Host parish events\n3. Generate rental income"]);
        foreach ([['Foundation & substructure', 'Materials', 1, 1800000], ['Walling (machine-cut stone)', 'Materials', 1, 2400000], ['Roofing (steel trusses & sheets)', 'Materials', 1, 2100000],
            ['Labour - masons & fundis', 'Labour', 10, 180000], ['Electrical & plumbing', 'Services', 1, 950000], ['Architect & structural engineer', 'Professional Fees', 1, 750000],
            ['Finishes, doors & windows', 'Materials', 1, 1500000], ['Contingency (5%)', 'Contingency', 1, 600000]] as [$item, $cat, $qty, $cost]) {
            ProjectBudgetItem::create(['project_id' => $p->id, 'item' => $item, 'category' => $cat, 'quantity' => $qty, 'unit_cost' => $cost]);
        }
        foreach ([['Approvals & architectural drawings', 'done', -7, 1], ['Foundation complete', 'done', -4, 2], ['Walling to ring beam', 'in_progress', 2, 3],
            ['Roofing', 'pending', 5, 2], ['Finishes & commissioning', 'pending', 10, 2]] as [$t, $s, $months, $w]) {
            ProjectMilestone::create(['project_id' => $p->id, 'title' => $t, 'status' => $s, 'due_date' => now()->addMonths($months)->toDateString(), 'weight' => $w, 'responsible' => 'Building Committee']);
        }
        ProjectFundingSource::create(['project_id' => $p->id, 'source_name' => 'Diocesan Development Grant', 'source_type' => 'grant', 'amount_committed' => 3000000, 'amount_received' => 1500000, 'expected_on' => now()->addMonths(3)->toDateString()]);
        ProjectFundingSource::create(['project_id' => $p->id, 'source_name' => 'Parish Reserves', 'source_type' => 'internal', 'amount_committed' => 1000000, 'amount_received' => 1000000]);
        foreach ([['Foundation works payment', 1650000, -6], ['Stone & cement purchase', 1300000, -3], ['Labour - Phase 1', 900000, -2], ['Architect fees', 750000, -7]] as [$desc, $amt, $m]) {
            $this->txn($projAccount, 'expense', $c['Construction'], $amt, now()->addMonths($m), $desc, $p->id);
        }
        $this->txn($projAccount, 'income', $c['Grants'], 1500000, now()->subMonths(6), 'Diocesan grant - 1st tranche', $p->id);
        $this->txn($projAccount, 'income', $c['Donations'], 1000000, now()->subMonths(7), 'Transfer from parish reserves', $p->id);

        $campaign = Campaign::create(['project_id' => $p->id, 'owner_type' => 'org_unit', 'owner_id' => $cathedral->id, 'account_id' => $projAccount->id, 'category_id' => $c['Harambee / Fundraising']->id,
            'name' => 'Parish Hall Harambee', 'type' => 'harambee', 'target_amount' => 8000000, 'start_date' => now()->subMonths(6)->toDateString(), 'end_date' => now()->addMonths(6)->toDateString()]);
        $cathedralMembers = array_values(array_filter($members, fn ($m) => str_starts_with(OrgUnit::find($m->unit_id)->path, $cathedral->path) && $m->relationship_to_head === 'head'));
        foreach (array_slice($cathedralMembers, 0, 14) as $i => $m) {
            $donor = Donor::create(['unit_id' => $m->unit_id, 'type' => 'family', 'member_id' => $m->id, 'family_id' => $m->family_id, 'name' => $m->first_name.' '.$m->last_name, 'phone' => $m->phone]);
            $pledge = Pledge::create(['campaign_id' => $campaign->id, 'donor_id' => $donor->id, 'amount' => mt_rand(5, 30) * 10000, 'pledge_date' => now()->subMonths(5)->toDateString(), 'due_date' => now()->addMonths(5)->toDateString()]);
            for ($k = 0; $k < mt_rand(1, 3); $k++) {
                Contribution::create(['campaign_id' => $campaign->id, 'donor_id' => $donor->id, 'pledge_id' => $pledge->id, 'amount' => mt_rand(2, 10) * 10000,
                    'contribution_date' => now()->subDays(mt_rand(5, 150))->toDateString(), 'payment_method' => ['mpesa', 'cash', 'bank'][mt_rand(0, 2)], 'reference' => 'Q'.strtoupper(substr(md5((string) mt_rand()), 0, 9))]);
            }
        }
        $corp = Donor::create(['unit_id' => $cathedral->id, 'type' => 'organization', 'name' => 'St. Mary Catholic Professionals Network', 'email' => 'info@professionals.test']);
        Contribution::create(['campaign_id' => $campaign->id, 'donor_id' => $corp->id, 'amount' => 750000, 'contribution_date' => now()->subMonths(2)->toDateString(), 'payment_method' => 'bank', 'reference' => 'EFT-22019']);

        // Group project (owned by Youth group, kept in the group's own books)
        $youth = collect($groups)->first(fn ($g) => $g->category === 'Youth' && $g->unit_id === $cathedral->id);
        $youthAcct = Account::where('owner_type', 'group')->where('owner_id', $youth->id)->first();
        $yp = Project::create(['owner_type' => 'group', 'owner_id' => $youth->id, 'code' => 'YTH-01', 'name' => 'Youth Music Instruments', 'category' => 'equipment',
            'status' => 'fundraising', 'priority' => 'medium', 'budget_amount' => 450000, 'funding_target' => 450000, 'account_id' => $youthAcct->id,
            'planned_start' => now()->toDateString(), 'planned_end' => now()->addMonths(4)->toDateString(), 'description' => 'Keyboard, drum set and PA system for youth Masses.']);
        foreach ([['Keyboard', 1, 120000], ['Drum set', 1, 95000], ['PA system & microphones', 1, 235000]] as [$i, $q, $u]) {
            ProjectBudgetItem::create(['project_id' => $yp->id, 'item' => $i, 'category' => 'Equipment', 'quantity' => $q, 'unit_cost' => $u]);
        }
        $yc = Campaign::create(['project_id' => $yp->id, 'owner_type' => 'group', 'owner_id' => $youth->id, 'account_id' => $youthAcct->id, 'category_id' => $c['Harambee / Fundraising']->id,
            'name' => 'Youth Instruments Drive', 'type' => 'project', 'target_amount' => 450000, 'start_date' => now()->subMonth()->toDateString()]);
        $yd = Donor::create(['unit_id' => $youth->unit_id, 'type' => 'individual', 'name' => 'Well-wisher (anonymous)', 'is_anonymous' => true]);
        Contribution::create(['campaign_id' => $yc->id, 'donor_id' => $yd->id, 'amount' => 60000, 'contribution_date' => now()->subDays(12)->toDateString(), 'payment_method' => 'mpesa']);

        // SCC project
        $scc = Scc::first();
        $sccAcct = Account::where('owner_type', 'scc')->where('owner_id', $scc->id)->first();
        $sp = Project::create(['owner_type' => 'scc', 'owner_id' => $scc->id, 'name' => 'Support for orphaned children school fees', 'category' => 'welfare',
            'status' => 'planning', 'budget_amount' => 120000, 'funding_target' => 120000, 'account_id' => $sccAcct->id, 'planned_start' => now()->addMonth()->toDateString()]);
        ProjectMilestone::create(['project_id' => $sp->id, 'title' => 'Identify beneficiaries', 'status' => 'in_progress', 'weight' => 1]);
        ProjectMilestone::create(['project_id' => $sp->id, 'title' => 'Pay Term 1 fees', 'status' => 'pending', 'weight' => 2]);

        // General giving campaigns per parish
        foreach ($parishes as $parish) {
            Campaign::create(['owner_type' => 'org_unit', 'owner_id' => $parish->id, 'account_id' => $mainAccounts[$parish->id]->id, 'category_id' => $c['Thanksgiving']->id,
                'name' => 'Annual Thanksgiving '.now()->year, 'type' => 'thanksgiving', 'target_amount' => 500000, 'start_date' => now()->startOfYear()->toDateString(), 'end_date' => now()->endOfYear()->toDateString()]);
            Campaign::create(['owner_type' => 'org_unit', 'owner_id' => $parish->id, 'account_id' => $mainAccounts[$parish->id]->id, 'category_id' => $c['Tithe']->id,
                'name' => 'Tithe', 'type' => 'tithe', 'start_date' => now()->startOfYear()->toDateString()]);
        }
    }

    private function communications(OrgUnit $diocese, array $parishes, array $groups): void
    {
        Announcement::create(['unit_id' => $diocese->id, 'title' => 'Pastoral Letter for Advent', 'category' => 'liturgy', 'is_pinned' => true, 'publish_at' => now()->subDays(2),
            'author_name' => 'The Bishop', 'body' => "Dear brothers and sisters in Christ,\n\nAs we begin the holy season of Advent, let us prepare our hearts for the coming of the Lord through prayer, the sacrament of reconciliation and works of charity.\n\nEvery parish shall hold a penitential service before Christmas."]);
        Announcement::create(['unit_id' => $diocese->id, 'title' => 'Diocesan Youth Day', 'category' => 'youth', 'publish_at' => now()->subDay(),
            'body' => 'All parishes are invited to the Diocesan Youth Day at the Cathedral grounds. Registration through parish youth coordinators.']);
        foreach ($parishes as $i => $parish) {
            Announcement::create(['unit_id' => $parish->id, 'title' => 'Mass schedule over the festive season', 'category' => 'notice', 'publish_at' => now()->subDays($i),
                'body' => "Christmas Eve: 8:00 pm\nChristmas Day: 7:00 am, 9:00 am, 11:00 am\nNew Year's Eve vigil: 10:00 pm"]);
            Announcement::create(['unit_id' => $parish->id, 'title' => 'Wedding banns', 'category' => 'wedding_banns', 'publish_at' => now()->subDays(3),
                'body' => 'First announcement of the banns of marriage between Peter Mwangi and Grace Achieng. Anyone who knows of any impediment should inform the parish priest.', 'expires_at' => now()->addWeeks(3)]);
            Event::create(['unit_id' => $parish->id, 'title' => 'Parish Council Meeting', 'type' => 'meeting', 'location' => 'Parish Office', 'starts_at' => now()->addDays(4 + $i)->setTime(14, 0), 'ends_at' => now()->addDays(4 + $i)->setTime(17, 0)]);
            Event::create(['unit_id' => $parish->id, 'title' => 'Penitential Service', 'type' => 'sacrament', 'location' => 'Main Church', 'starts_at' => now()->addDays(10 + $i)->setTime(16, 0)]);
            Event::create(['unit_id' => $parish->id, 'title' => 'First Holy Communion Mass', 'type' => 'mass', 'location' => 'Main Church', 'starts_at' => now()->addDays(20 + $i)->setTime(10, 0)]);
        }
        Event::create(['unit_id' => $diocese->id, 'title' => 'Diocesan Youth Day', 'type' => 'activity', 'location' => 'Cathedral Grounds', 'starts_at' => now()->addDays(14)->setTime(8, 0), 'ends_at' => now()->addDays(14)->setTime(17, 0)]);
        Event::create(['unit_id' => $diocese->id, 'title' => 'Chrism Mass', 'type' => 'mass', 'location' => 'Cathedral', 'starts_at' => now()->addMonths(4)->setTime(10, 0)]);
        $cwa = collect($groups)->firstWhere('category', 'CWA');
        Event::create(['group_id' => $cwa->id, 'title' => 'CWA Monthly Meeting', 'type' => 'meeting', 'location' => 'Parish Hall', 'starts_at' => now()->addDays(6)->setTime(14, 0), 'recurrence' => 'monthly']);
        Announcement::create(['group_id' => $cwa->id, 'title' => 'CWA uniform contributions', 'category' => 'notice', 'publish_at' => now(), 'body' => 'Members are reminded to clear their uniform contributions by the end of the month.']);
    }

    private function bookings(array $parishes, array $members): void
    {
        $types = [
            ['Mass Intention', 'mass_intention', 'Request a Mass to be offered for a loved one, thanksgiving or special intention.', 'Name(s) and intention', 0, false, 500],
            ['Baptism', 'baptism', 'Baptism of infants and children.', "Birth certificate\nParents' marriage certificate (if married in church)\nGodparents must be confirmed Catholics\nAttend baptism class", 14, true, 1000],
            ['Holy Matrimony', 'marriage', 'Celebration of the sacrament of marriage.', "Baptism & confirmation certificates\nPre-marriage counselling (3 months)\nPublication of banns (3 Sundays)", 90, false, 5000],
            ['Funeral Mass', 'funeral', 'Requiem Mass and burial rites.', 'Burial permit; parish membership card', 0, false, 0],
            ['Confession / Spiritual Counselling', 'confession', 'Private appointment with a priest.', '', 0, true, 0],
            ['House / Property Blessing', 'blessing', 'Blessing of a new home, business or vehicle.', '', 3, false, 1000],
            ['Anointing of the Sick', 'anointing', 'Priest visit to the sick at home or hospital.', '', 0, false, 0],
            ['Sacramental Certificate', 'certificate', 'Request a baptism / marriage certificate copy.', 'National ID copy', 2, false, 200],
        ];
        foreach ($parishes as $parish) {
            $typeModels = [];
            foreach ($types as [$name, $code, $desc, $req, $lead, $slot, $offering]) {
                $typeModels[$code] = ServiceType::create(['unit_id' => $parish->id, 'name' => $name, 'code' => $code, 'description' => $desc, 'requirements' => $req,
                    'lead_time_days' => $lead, 'requires_slot' => $slot, 'suggested_offering' => $offering, 'duration_minutes' => $code === 'confession' ? 30 : 60]);
            }
            for ($d = 1; $d <= 21; $d++) {
                $date = now()->addDays($d);
                if ($date->isSaturday()) {
                    ServiceSlot::create(['unit_id' => $parish->id, 'service_type_id' => $typeModels['confession']->id, 'officiant' => 'Fr. Parish Priest', 'date' => $date->toDateString(), 'start_time' => '09:00', 'end_time' => '12:00', 'capacity' => 6, 'location' => 'Confessional']);
                }
                if ($date->isSunday() && $d >= 14) {
                    ServiceSlot::create(['unit_id' => $parish->id, 'service_type_id' => $typeModels['baptism']->id, 'officiant' => 'Fr. Assistant Priest', 'date' => $date->toDateString(), 'start_time' => '13:00', 'end_time' => '15:00', 'capacity' => 10, 'location' => 'Main Church']);
                }
            }
            $local = array_values(array_filter($members, fn ($m) => str_starts_with(OrgUnit::find($m->unit_id)->path, $parish->path) && $m->relationship_to_head === 'head'));
            foreach (array_slice($local, 0, 4) as $i => $m) {
                Booking::create(['unit_id' => $parish->id, 'service_type_id' => $typeModels['mass_intention']->id, 'member_id' => $m->id, 'requester_name' => "{$m->first_name} {$m->last_name}",
                    'phone' => $m->phone, 'preferred_date' => now()->addDays(3 + $i)->toDateString(), 'preferred_time' => '07:00',
                    'details' => ['Thanksgiving for good health', 'Eternal rest of the late Agnes '.$m->last_name, 'Success in exams for the children', 'Special intention'][$i],
                    'status' => $i === 0 ? 'approved' : 'pending', 'scheduled_at' => $i === 0 ? now()->addDays(3)->setTime(7, 0) : null, 'offering_amount' => 500]);
            }
        }
    }

    private function users(OrgUnit $diocese, array $parishes, array $groups, array $members): void
    {
        $mk = function (string $name, string $email, ?string $unitId, ?string $role, array $extra = []) {
            $u = User::create(['name' => $name, 'email' => $email, 'password' => 'password'] + $extra);
            if ($unitId && $role) {
                RoleAssignment::create(['user_id' => $u->id, 'unit_id' => $unitId, 'role' => $role]);
            }

            return $u;
        };
        $mk('System Administrator', 'admin@church.test', null, null, ['is_super_admin' => true]);
        $mk('Diocesan Chancellor', 'diocese@church.test', $diocese->id, 'admin');
        $mk('Diocesan Finance Officer', 'finance@church.test', $diocese->id, 'treasurer');
        $deanery = OrgUnit::find($parishes[0]->parent_id);
        $mk('Dean, Central Deanery', 'dean@church.test', $deanery->id, 'auditor');
        $mk('Fr. Parish Priest', 'priest@church.test', $parishes[0]->id, 'priest');
        $mk('Parish Secretary', 'secretary@church.test', $parishes[0]->id, 'secretary');
        $mk('Parish Treasurer', 'treasurer@church.test', $parishes[0]->id, 'treasurer');

        // A group treasurer with no unit role - gets access via office held.
        $youth = collect($groups)->first(fn ($g) => $g->category === 'Youth' && $g->unit_id === $parishes[0]->id);
        $pos = LeadershipPosition::where('owner_type', 'group')->where('owner_id', $youth->id)->where('role', 'treasurer')->first();
        if ($pos) {
            $m = Member::find($pos->member_id);
            $mk("{$m->first_name} {$m->last_name} (Youth Treasurer)", 'youth.treasurer@church.test', $m->unit_id, 'member', ['member_id' => $m->id, 'home_unit_id' => $m->unit_id]);
        }

        $faithful = collect($members)->first(fn ($m) => $m->relationship_to_head === 'spouse' && str_starts_with(OrgUnit::find($m->unit_id)->path, $parishes[0]->path));
        $mk("{$faithful->first_name} {$faithful->last_name}", 'faithful@church.test', $faithful->unit_id, 'member', ['member_id' => $faithful->id, 'home_unit_id' => $faithful->unit_id]);
    }
}
