<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GroupMember extends Model
{
    use Syncable;

    protected $casts = ['joined_on' => 'date:Y-m-d'];

    protected function unitParents(): array
    {
        return ['group_id' => Group::class];
    }

    public static function rules(?Model $existing = null): array
    {
        return [
            'group_id' => 'required|uuid|exists:groups,id',
            'member_id' => 'required|uuid|exists:members,id',
            'joined_on' => 'nullable|date',
            'status' => 'nullable|in:active,inactive',
        ];
    }

    public function validateBusinessRules(): array
    {
        $dupe = static::where('group_id', $this->group_id)->where('member_id', $this->member_id)
            ->where('id', '!=', $this->id)->exists();

        return $dupe ? ['member_id' => ['This member is already in the group.']] : [];
    }

    public function syncOwnerRef(): ?string
    {
        return 'group:'.$this->group_id;
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
