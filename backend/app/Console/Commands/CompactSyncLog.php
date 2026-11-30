<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CompactSyncLog extends Command
{
    protected $signature = 'sync:compact';

    protected $description = 'Remove superseded sync_changes rows (keeps the latest change per record) so first-time syncs are fast';

    public function handle(): int
    {
        $deleted = DB::table('sync_changes as c')
            ->whereExists(fn ($q) => $q->from('sync_changes as newer')
                ->whereColumn('newer.entity', 'c.entity')->whereColumn('newer.record_id', 'c.record_id')
                ->whereColumn('newer.id', '>', 'c.id'))
            ->delete();
        DB::table('sync_mutations')->where('created_at', '<', now()->subDays(90))->delete();
        $this->info("Removed $deleted superseded change rows.");

        return self::SUCCESS;
    }
}
