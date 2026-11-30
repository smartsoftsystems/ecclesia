<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SyncConflict extends Model
{
    protected $guarded = [];

    protected $casts = ['client_data' => 'array', 'server_data' => 'array', 'resolved_at' => 'datetime'];
}
