<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Booking;
use App\Models\Campaign;
use App\Models\Contribution;
use App\Models\Event;
use App\Models\Family;
use App\Models\Group;
use App\Models\Member;
use App\Models\OrgUnit;
use App\Models\Project;
use App\Models\Scc;
use App\Models\Transaction;
use App\Services\FinanceService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function __construct(private FinanceService $finance) {}

    private function unitFor(Request $request): OrgUnit
    {
        $access = $request->user()->access();
        $unitId = $request->query('unit_id');
        if (! $unitId) {
            // Default to the highest unit the user is assigned to.
            $assignments = $access->toArray()['assignments'];
            $unitId = collect($assignments)->sortBy(fn ($a) => substr_count($a['unit_path'], '/'))->first()['unit_id']
                ?? OrgUnit::whereNull('parent_id')->value('id');
        }
        $unit = OrgUnit::findOrFail($unitId);
        if (! in_array($unit->id, $access->visibleUnitIds(), true)) {
            throw new AuthorizationException('You do not have access to this unit.');
        }

        return $unit;
    }

    /** Bird's-eye overview of a unit and everything below it. */
    public function dashboard(Request $request)
    {
        $unit = $this->unitFor($request);
        $access = $request->user()->access();
        $subtree = $unit->descendantIds();
        $in = fn (string $module) => array_values(array_intersect($subtree, $access->unitsWith("$module.read")));

        $levelCounts = OrgUnit::whereIn('id', $subtree)->where('id', '!=', $unit->id)
            ->selectRaw('level, count(*) as total')->groupBy('level')->pluck('total', 'level');

        $memberUnits = $in('members');
        $yearStart = now()->startOfYear()->toDateString();
        $financeUnits = $in('finance');

        return [
            'unit' => $unit->only(['id', 'name', 'level', 'path']),
            'structure' => $levelCounts,
            'membership' => $memberUnits ? [
                'members' => Member::whereIn('unit_id', $memberUnits)->where('status', 'active')->count(),
                'families' => Family::whereIn('unit_id', $memberUnits)->count(),
                'sccs' => Scc::whereIn('unit_id', $memberUnits)->count(),
                'by_gender' => Member::whereIn('unit_id', $memberUnits)->where('status', 'active')
                    ->selectRaw('gender, count(*) as total')->groupBy('gender')->pluck('total', 'gender'),
            ] : null,
            'groups' => Group::whereIn('unit_id', $subtree)->where('is_active', true)->count(),
            'finance' => $financeUnits ? $this->finance->totals($financeUnits, $yearStart, null) + ['period_from' => $yearStart] : null,
            'projects' => Project::whereIn('unit_id', $subtree)->whereNotIn('status', ['completed', 'cancelled'])
                ->orderByDesc('budget_amount')->limit(6)->get()
                ->map(fn ($p) => $this->projectSnapshot($p)),
            'campaigns' => Campaign::whereIn('unit_id', $subtree)->where('status', 'active')->limit(6)->get()
                ->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'target' => (float) $c->target_amount,
                    'raised' => (float) Contribution::where('campaign_id', $c->id)->sum('amount')]),
            'upcoming_events' => Event::whereIn('unit_id', array_merge($subtree, $unit->ancestorIds()))
                ->where('starts_at', '>=', now()->startOfDay())->where('status', 'scheduled')
                ->orderBy('starts_at')->limit(6)->get(['id', 'title', 'starts_at', 'location', 'type', 'unit_id']),
            'bookings' => [
                'pending' => Booking::whereIn('unit_id', $in('bookings'))->where('status', 'pending')->count(),
                'upcoming' => Booking::whereIn('unit_id', $in('bookings'))->where('status', 'approved')
                    ->where('scheduled_at', '>=', now())->count(),
            ],
        ];
    }

    public function finance(Request $request)
    {
        $unit = $this->unitFor($request);
        $allowed = $request->user()->access()->unitsWith('finance.read');
        if (! in_array($unit->id, $allowed, true)) {
            throw new AuthorizationException('You do not have finance access at this unit.');
        }

        return $this->finance->consolidated($unit, $allowed, $request->query('from'), $request->query('to'));
    }

    public function accountStatement(Request $request, Account $account)
    {
        $access = $request->user()->access();
        if (! $access->canOnUnit('finance.read', $account->unit_id) && ! $access->canViaOfficial('finance.read', $account->syncOwnerRef())) {
            throw new AuthorizationException;
        }

        return $this->finance->statement($account, $request->query('from'), $request->query('to'));
    }

    public function project(Request $request, Project $project)
    {
        if (! $request->user()->access()->canRead($project)) {
            throw new AuthorizationException;
        }
        $budget = $project->budgetItems()->get();

        return $this->projectSnapshot($project) + [
            'budget_lines' => $budget->groupBy(fn ($b) => $b->category ?: 'General')
                ->map(fn ($g, $cat) => ['category' => $cat, 'amount' => round($g->sum('amount'), 2)])->values(),
            'milestones' => $project->milestones()->orderBy('due_date')->get(),
            'funding_sources' => $project->fundingSources()->get(),
            'expenses_by_category' => Transaction::where('project_id', $project->id)->where('type', 'expense')->where('status', 'posted')
                ->leftJoin('finance_categories', 'finance_categories.id', '=', 'transactions.category_id')
                ->selectRaw("COALESCE(finance_categories.name, 'Other') as category, SUM(amount) as total")
                ->groupBy('finance_categories.name')->get(),
        ];
    }

    private function projectSnapshot(Project $p): array
    {
        $budget = round($p->budgetItems()->get()->sum('amount') ?: (float) $p->budget_amount, 2);
        $campaignIds = Campaign::where('project_id', $p->id)->pluck('id');
        $contributed = (float) Contribution::whereIn('campaign_id', $campaignIds)->sum('amount');
        $otherFunding = (float) $p->fundingSources()->sum('amount_received');
        $spent = (float) Transaction::where('project_id', $p->id)->where('type', 'expense')->where('status', 'posted')->sum('amount');
        $raised = $contributed + $otherFunding;

        return [
            'id' => $p->id, 'name' => $p->name, 'status' => $p->status, 'progress' => $p->progress,
            'owner_type' => $p->owner_type, 'owner_name' => $p->ownerModel()?->name,
            'budget' => $budget, 'raised' => round($raised, 2), 'spent' => round($spent, 2),
            'committed' => round((float) $p->fundingSources()->sum('amount_committed'), 2),
            'funding_gap' => round(max(0, $budget - $raised), 2),
            'funded_percent' => $budget > 0 ? round(min(100, $raised / $budget * 100), 1) : 0,
            'budget_used_percent' => $budget > 0 ? round($spent / $budget * 100, 1) : 0,
            'planned_end' => $p->planned_end?->toDateString(),
        ];
    }
}
