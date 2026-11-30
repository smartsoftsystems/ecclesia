<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\LiturgicalDay;
use App\Services\LiturgicalCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LiturgyController extends Controller
{
    /** Calendar for a date range: stored (edited) days take precedence over computed ones. */
    public function range(Request $request)
    {
        $data = $request->validate(['from' => 'required|date', 'to' => 'required|date|after_or_equal:from']);
        $from = CarbonImmutable::parse($data['from']);
        $to = CarbonImmutable::parse($data['to']);
        abort_if($from->diffInDays($to) > 400, 422, 'Range too large.');

        $visible = $request->user()->access()->visibleUnitIds();
        $stored = LiturgicalDay::whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->where(fn ($q) => $q->whereNull('unit_id')->orWhereIn('unit_id', $visible))
            ->get()->sortBy(fn ($d) => $d->unit_id ? 0 : 1) // local overrides first
            ->unique(fn ($d) => $d->date->toDateString())->keyBy(fn ($d) => $d->date->toDateString());

        $calendar = new LiturgicalCalendar;
        $days = [];
        for ($d = $from; $d->lte($to); $d = $d->addDay()) {
            $key = $d->toDateString();
            $days[] = isset($stored[$key])
                ? $stored[$key]->toSyncArray() + ['source' => 'stored']
                : $calendar->describe($d) + ['source' => 'computed'];
        }

        return $days;
    }

    /** Persist the computed calendar for a year so the office can add readings & reflections. */
    public function generate(Request $request)
    {
        $data = $request->validate(['year' => 'required|integer|between:2000,2100', 'unit_id' => 'nullable|uuid|exists:org_units,id']);
        $access = $request->user()->access();
        $unitId = $data['unit_id'] ?? null;
        if (! ($unitId ? $access->canOnUnit('pastoral.write', $unitId) : $access->isSuperAdmin())) {
            throw new AuthorizationException;
        }

        $created = 0;
        DB::transaction(function () use ($data, $unitId, &$created) {
            $existing = LiturgicalDay::whereYear('date', $data['year'])->where('unit_id', $unitId)
                ->pluck('date')->map(fn ($d) => $d->toDateString())->flip();
            foreach ((new LiturgicalCalendar)->generate($data['year']) as $date => $day) {
                if (! isset($existing[$date])) {
                    LiturgicalDay::create($day + ['unit_id' => $unitId]);
                    $created++;
                }
            }
        });

        return ['created' => $created];
    }
}
