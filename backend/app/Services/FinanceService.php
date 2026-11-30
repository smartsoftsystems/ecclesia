<?php

namespace App\Services;

use App\Models\Account;
use App\Models\OrgUnit;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;

/**
 * Bird's-eye financial reporting. Every unit, group and SCC keeps its own
 * books; these reports roll them up the hierarchy without merging them.
 */
class FinanceService
{
    private function inflowTypes(): array
    {
        return ['income', 'transfer_in'];
    }

    /** Aggregate income/expense for a set of units in a period, optionally split by owner type. */
    public function totals(array $unitIds, ?string $from, ?string $to): array
    {
        $rows = Transaction::query()
            ->join('accounts', 'accounts.id', '=', 'transactions.account_id')
            ->whereIn('transactions.unit_id', $unitIds)
            ->where('transactions.status', 'posted')
            ->whereNull('accounts.deleted_at')
            ->when($from, fn ($q) => $q->where('txn_date', '>=', $from))
            ->when($to, fn ($q) => $q->where('txn_date', '<=', $to))
            ->groupBy('accounts.owner_type', 'transactions.type')
            ->select('accounts.owner_type', 'transactions.type', DB::raw('SUM(transactions.amount) as total'))
            ->get();

        $byOwner = [];
        $income = $expense = 0.0;
        foreach ($rows as $r) {
            $isIn = in_array($r->type, $this->inflowTypes(), true);
            // Internal transfers are excluded from income/expense totals.
            $isTransfer = str_starts_with($r->type, 'transfer');
            $byOwner[$r->owner_type] ??= ['income' => 0.0, 'expense' => 0.0];
            if (! $isTransfer) {
                $key = $isIn ? 'income' : 'expense';
                $byOwner[$r->owner_type][$key] += (float) $r->total;
                $isIn ? $income += (float) $r->total : $expense += (float) $r->total;
            }
        }

        return [
            'income' => round($income, 2),
            'expense' => round($expense, 2),
            'net' => round($income - $expense, 2),
            'balance' => $this->closingBalance($unitIds, $to),
            'by_owner_type' => $byOwner,
        ];
    }

    public function closingBalance(array $unitIds, ?string $asOf = null): float
    {
        $opening = (float) Account::whereIn('unit_id', $unitIds)->sum('opening_balance');
        $movement = (float) Transaction::whereIn('transactions.unit_id', $unitIds)
            ->join('accounts', 'accounts.id', '=', 'transactions.account_id')
            ->whereNull('accounts.deleted_at')
            ->where('transactions.status', 'posted')
            ->when($asOf, fn ($q) => $q->where('txn_date', '<=', $asOf))
            ->sum(DB::raw("CASE WHEN transactions.type IN ('income','transfer_in') THEN transactions.amount ELSE -transactions.amount END"));

        return round($opening + $movement, 2);
    }

    public function consolidated(OrgUnit $root, array $allowedUnitIds, ?string $from, ?string $to): array
    {
        $subtree = array_values(array_intersect($root->descendantIds(), $allowedUnitIds));

        $children = $root->children()->orderBy('name')->get()
            ->filter(fn ($c) => in_array($c->id, $allowedUnitIds, true))
            ->map(function (OrgUnit $child) use ($from, $to, $allowedUnitIds) {
                $ids = array_values(array_intersect($child->descendantIds(), $allowedUnitIds));

                return ['unit_id' => $child->id, 'name' => $child->name, 'level' => $child->level] + $this->totals($ids, $from, $to);
            })->values();

        $byCategory = Transaction::query()
            ->leftJoin('finance_categories', 'finance_categories.id', '=', 'transactions.category_id')
            ->whereIn('transactions.unit_id', $subtree)->where('transactions.status', 'posted')
            ->whereIn('transactions.type', ['income', 'expense'])
            ->when($from, fn ($q) => $q->where('txn_date', '>=', $from))
            ->when($to, fn ($q) => $q->where('txn_date', '<=', $to))
            ->groupBy('transactions.type', 'finance_categories.name')
            ->select('transactions.type', DB::raw("COALESCE(finance_categories.name, 'Uncategorised') as category"), DB::raw('SUM(transactions.amount) as total'))
            ->orderByDesc('total')->get()
            ->groupBy('type')->map(fn ($g) => $g->map(fn ($r) => ['category' => $r->category, 'total' => round((float) $r->total, 2)])->values());

        $monthly = Transaction::query()
            ->whereIn('unit_id', $subtree)->where('status', 'posted')->whereIn('type', ['income', 'expense'])
            ->where('txn_date', '>=', now()->subMonths(11)->startOfMonth()->toDateString())
            ->groupBy(DB::raw('substr(txn_date, 1, 7)'), 'type')
            ->select(DB::raw('substr(txn_date, 1, 7) as month'), 'type', DB::raw('SUM(amount) as total'))
            ->orderBy('month')->get()
            ->groupBy('month')->map(fn ($g, $month) => [
                'month' => $month,
                'income' => round((float) $g->where('type', 'income')->sum('total'), 2),
                'expense' => round((float) $g->where('type', 'expense')->sum('total'), 2),
            ])->values();

        $ownBooks = $this->totals([$root->id], $from, $to);

        return [
            'unit' => ['id' => $root->id, 'name' => $root->name, 'level' => $root->level],
            'period' => ['from' => $from, 'to' => $to],
            'currency' => config('church.currency'),
            'total' => $this->totals($subtree, $from, $to),
            'own_books' => $ownBooks,
            'children' => $children,
            'by_category' => $byCategory,
            'monthly' => $monthly,
            'accounts' => $this->accountBalances($subtree),
        ];
    }

    public function accountBalances(array $unitIds): array
    {
        $sums = Transaction::whereIn('unit_id', $unitIds)->where('status', 'posted')
            ->groupBy('account_id')
            ->select('account_id', DB::raw("SUM(CASE WHEN type IN ('income','transfer_in') THEN amount ELSE -amount END) as movement"))
            ->pluck('movement', 'account_id');

        return Account::whereIn('unit_id', $unitIds)->orderBy('owner_type')->orderBy('name')->get()
            ->map(fn (Account $a) => [
                'id' => $a->id, 'name' => $a->name, 'owner_type' => $a->owner_type, 'owner_id' => $a->owner_id,
                'owner_name' => $a->ownerModel()?->name, 'unit_id' => $a->unit_id, 'type' => $a->type,
                'balance' => round((float) $a->opening_balance + (float) ($sums[$a->id] ?? 0), 2),
            ])->all();
    }

    public function statement(Account $account, ?string $from, ?string $to): array
    {
        $opening = $from ? $account->balance(date('Y-m-d', strtotime($from.' -1 day'))) : (float) $account->opening_balance;
        $running = $opening;
        $lines = $account->transactions()->with('category:id,name')->where('status', 'posted')
            ->when($from, fn ($q) => $q->where('txn_date', '>=', $from))
            ->when($to, fn ($q) => $q->where('txn_date', '<=', $to))
            ->orderBy('txn_date')->orderBy('created_at')->get()
            ->map(function (Transaction $t) use (&$running) {
                $in = in_array($t->type, ['income', 'transfer_in'], true);
                $running += $in ? (float) $t->amount : -(float) $t->amount;

                return [
                    'id' => $t->id, 'date' => $t->txn_date->toDateString(), 'type' => $t->type,
                    'category' => $t->category?->name, 'description' => $t->description, 'reference' => $t->reference,
                    'debit' => $in ? null : (float) $t->amount, 'credit' => $in ? (float) $t->amount : null,
                    'balance' => round($running, 2),
                ];
            });

        return ['account' => $account->only(['id', 'name', 'type', 'owner_type', 'owner_id']), 'opening_balance' => round($opening, 2),
            'closing_balance' => round($running, 2), 'lines' => $lines];
    }
}
