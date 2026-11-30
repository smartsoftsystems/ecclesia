<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A gift towards a campaign. When the campaign (or the contribution) names a
 * receiving account, a matching income transaction is posted automatically so
 * the giving register and the books never drift apart.
 */
class Contribution extends Model
{
    use Syncable;

    protected $casts = ['amount' => 'decimal:2', 'contribution_date' => 'date:Y-m-d'];

    protected static function booted(): void
    {
        static::creating(function (Contribution $c) {
            if (! $c->receipt_no) {
                $c->receipt_no = 'RC-'.now()->format('ymd').'-'.strtoupper(substr(str_replace('-', '', (string) $c->id), -6));
            }
        });

        static::saved(function (Contribution $c) {
            $c->postToLedger();
            if ($c->pledge_id) {
                Pledge::find($c->pledge_id)?->refreshStatus();
            }
        });

        static::deleted(function (Contribution $c) {
            if ($c->transaction_id) {
                Transaction::find($c->transaction_id)?->delete();
            }
            if ($c->pledge_id) {
                Pledge::find($c->pledge_id)?->refreshStatus();
            }
        });
    }

    protected function unitParents(): array
    {
        return ['campaign_id' => Campaign::class];
    }

    public static function rules(?Model $existing = null): array
    {
        return [
            'campaign_id' => 'required|uuid|exists:campaigns,id',
            'donor_id' => 'nullable|uuid|exists:donors,id',
            'pledge_id' => 'nullable|uuid|exists:pledges,id',
            'amount' => 'required|numeric|gt:0',
            'contribution_date' => 'required|date',
            'payment_method' => 'nullable|in:cash,mpesa,bank,cheque,card,in_kind,other',
            'reference' => 'nullable|string|max:80',
            'receipt_no' => 'nullable|string|max:40',
            'account_id' => 'nullable|uuid|exists:accounts,id',
            'in_kind_description' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:255',
        ];
    }

    public function syncOwnerRef(): ?string
    {
        return Campaign::withTrashed()->find($this->campaign_id)?->syncOwnerRef();
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function donor(): BelongsTo
    {
        return $this->belongsTo(Donor::class);
    }

    public function postToLedger(): void
    {
        if ($this->payment_method === 'in_kind') {
            return;
        }
        $campaign = Campaign::find($this->campaign_id);
        $accountId = $this->account_id ?: $campaign?->account_id;
        if (! $accountId) {
            return;
        }

        $txn = $this->transaction_id ? Transaction::withTrashed()->find($this->transaction_id) : null;
        $txn ??= new Transaction;
        $txn->fill([
            'account_id' => $accountId,
            'type' => 'income',
            'category_id' => $campaign?->category_id,
            'amount' => $this->amount,
            'txn_date' => $this->contribution_date,
            'description' => 'Contribution: '.($campaign?->name ?? ''),
            'reference' => $this->receipt_no,
            'payment_method' => in_array($this->payment_method, ['cash', 'mpesa', 'bank', 'cheque', 'card'], true) ? $this->payment_method : 'other',
            'party_name' => Donor::find($this->donor_id)?->name,
            'project_id' => $campaign?->project_id,
            'contribution_id' => $this->id,
            'status' => 'posted',
        ]);
        if ($txn->trashed()) {
            $txn->restore();
        }
        if ($txn->isDirty() || ! $txn->exists) {
            $txn->save();
        }
        if ($this->transaction_id !== $txn->id) {
            $this->transaction_id = $txn->id;
            $this->saveQuietly();
            $this->increment('version');
            SyncChange::record($this, false);
        }
    }
}
