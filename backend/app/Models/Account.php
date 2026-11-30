<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A book of account. Units, groups, SCCs and projects each own their own
 * accounts so their finances are kept independently; consolidated reports
 * roll them up the hierarchy.
 */
class Account extends Model
{
    use Syncable;

    protected $casts = ['opening_balance' => 'decimal:2', 'is_active' => 'boolean', 'opening_date' => 'date:Y-m-d'];

    public static function rules(?Model $existing = null): array
    {
        return [
            'owner_type' => 'required|in:org_unit,group,scc,project',
            'owner_id' => 'required|uuid',
            'name' => 'required|string|max:120',
            'type' => 'required|in:cash,bank,mobile_money,petty_cash',
            'bank_name' => 'nullable|string|max:120',
            'account_number' => 'nullable|string|max:60',
            'currency' => 'nullable|string|size:3',
            'opening_balance' => 'nullable|numeric',
            'opening_date' => 'nullable|date',
            'is_active' => 'boolean',
        ];
    }

    public function validateBusinessRules(): array
    {
        return $this->ownerModel() ? [] : ['owner_id' => ['The owner of this account does not exist.']];
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function balance(?string $asOf = null): float
    {
        $q = $this->transactions()->where('status', 'posted')->when($asOf, fn ($q) => $q->where('txn_date', '<=', $asOf));
        $in = (clone $q)->whereIn('type', ['income', 'transfer_in'])->sum('amount');
        $out = (clone $q)->whereIn('type', ['expense', 'transfer_out'])->sum('amount');

        return round((float) $this->opening_balance + $in - $out, 2);
    }
}
