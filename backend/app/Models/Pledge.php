<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Pledge extends Model
{
    use Syncable;

    protected $casts = ['amount' => 'decimal:2', 'pledge_date' => 'date:Y-m-d', 'due_date' => 'date:Y-m-d'];

    protected function unitParents(): array
    {
        return ['campaign_id' => Campaign::class];
    }

    public static function rules(?Model $existing = null): array
    {
        return [
            'campaign_id' => 'required|uuid|exists:campaigns,id',
            'donor_id' => 'required|uuid|exists:donors,id',
            'amount' => 'required|numeric|gt:0',
            'pledge_date' => 'required|date',
            'due_date' => 'nullable|date',
            'status' => 'nullable|in:open,fulfilled,cancelled',
            'notes' => 'nullable|string|max:255',
        ];
    }

    public function syncOwnerRef(): ?string
    {
        return Campaign::withTrashed()->find($this->campaign_id)?->syncOwnerRef();
    }

    public function contributions(): HasMany
    {
        return $this->hasMany(Contribution::class);
    }

    public function refreshStatus(): void
    {
        if ($this->status === 'cancelled') {
            return;
        }
        $paid = (float) $this->contributions()->sum('amount');
        $this->status = $paid >= (float) $this->amount ? 'fulfilled' : 'open';
        if ($this->isDirty('status')) {
            $this->save();
        }
    }
}
