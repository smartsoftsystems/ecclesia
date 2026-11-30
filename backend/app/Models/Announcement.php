<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Model;

class Announcement extends Model
{
    use Syncable;

    protected $casts = ['publish_at' => 'datetime', 'expires_at' => 'datetime', 'is_pinned' => 'boolean'];

    protected function unitParents(): array
    {
        return ['group_id' => Group::class];
    }

    public static function rules(?Model $existing = null): array
    {
        return [
            'unit_id' => 'required_without:group_id|nullable|uuid|exists:org_units,id',
            'group_id' => 'nullable|uuid|exists:groups,id',
            'title' => 'required|string|max:200',
            'body' => 'required|string',
            'category' => 'nullable|in:general,liturgy,notice,obituary,wedding_banns,youth,finance',
            'publish_at' => 'nullable|date',
            'expires_at' => 'nullable|date|after_or_equal:publish_at',
            'is_pinned' => 'boolean',
            'author_name' => 'nullable|string|max:120',
        ];
    }

    public function syncOwnerRef(): ?string
    {
        return $this->group_id ? 'group:'.$this->group_id : null;
    }
}
