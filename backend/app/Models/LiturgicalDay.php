<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Model;

/** One day of the liturgical calendar with its readings and a reflection. */
class LiturgicalDay extends Model
{
    use Syncable;

    protected $casts = ['date' => 'date:Y-m-d'];

    public static function rules(?Model $existing = null): array
    {
        return [
            'unit_id' => 'nullable|uuid|exists:org_units,id',
            'date' => 'required|date',
            'season' => 'required|in:advent,christmas,ordinary,lent,triduum,easter',
            'celebration' => 'nullable|string|max:200',
            'rank' => 'nullable|in:solemnity,feast,memorial,optional_memorial,sunday,weekday',
            'color' => 'nullable|in:green,violet,white,red,rose,black,gold',
            'sunday_cycle' => 'nullable|in:A,B,C',
            'weekday_cycle' => 'nullable|in:I,II',
            'first_reading' => 'nullable|string|max:150',
            'responsorial_psalm' => 'nullable|string|max:150',
            'second_reading' => 'nullable|string|max:150',
            'gospel_acclamation' => 'nullable|string|max:150',
            'gospel' => 'nullable|string|max:150',
            'readings_text' => 'nullable|string',
            'reflection' => 'nullable|string',
            'reflection_author' => 'nullable|string|max:120',
        ];
    }
}
