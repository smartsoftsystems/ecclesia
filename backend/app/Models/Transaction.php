<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Transaction extends Model
{
    use Syncable;

    protected $casts = ['amount' => 'decimal:2', 'txn_date' => 'date:Y-m-d'];

    protected function unitParents(): array
    {
        return ['account_id' => Account::class];
    }

    public static function rules(?Model $existing = null): array
    {
        return [
            'account_id' => 'required|uuid|exists:accounts,id',
            'type' => 'required|in:income,expense,transfer_in,transfer_out',
            'category_id' => 'nullable|uuid|exists:finance_categories,id',
            'amount' => 'required|numeric|gt:0',
            'txn_date' => 'required|date',
            'description' => 'nullable|string|max:255',
            'reference' => 'nullable|string|max:80',
            'payment_method' => 'nullable|in:cash,mpesa,bank,cheque,card,other',
            'party_name' => 'nullable|string|max:150',
            'member_id' => 'nullable|uuid',
            'project_id' => 'nullable|uuid|exists:projects,id',
            'contribution_id' => 'nullable|uuid',
            'transfer_id' => 'nullable|uuid',
            'status' => 'nullable|in:posted,void',
        ];
    }

    public function syncOwnerRef(): ?string
    {
        return Account::withTrashed()->find($this->account_id)?->syncOwnerRef();
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(FinanceCategory::class);
    }
}
