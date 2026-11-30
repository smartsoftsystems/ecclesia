<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SyncChange extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = ['deleted' => 'boolean'];

    public static function record(Model $model, bool $deleted): void
    {
        static::create([
            'entity' => $model->syncEntity(),
            'record_id' => $model->getKey(),
            'unit_id' => $model->unit_id,
            'owner_ref' => $model->syncOwnerRef(),
            'deleted' => $deleted,
        ]);
    }
}
