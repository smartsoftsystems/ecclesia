<?php

namespace App\Console\Commands;

use App\Models\LiturgicalDay;
use App\Services\LiturgicalCalendar;
use Illuminate\Console\Command;

class GenerateLiturgicalCalendar extends Command
{
    protected $signature = 'liturgy:generate {year} {--unit= : Org unit id for a local calendar (default: universal)}';

    protected $description = 'Generate the liturgical calendar (seasons, colours, cycles, principal feasts) for a year';

    public function handle(): int
    {
        $year = (int) $this->argument('year');
        $unit = $this->option('unit');
        $existing = LiturgicalDay::whereYear('date', $year)->where('unit_id', $unit)->pluck('date')->map->toDateString()->flip();
        $created = 0;
        foreach ((new LiturgicalCalendar)->generate($year) as $date => $day) {
            if (! isset($existing[$date])) {
                LiturgicalDay::create($day + ['unit_id' => $unit]);
                $created++;
            }
        }
        $this->info("Created $created liturgical days for $year.");

        return self::SUCCESS;
    }
}
