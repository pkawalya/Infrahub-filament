<?php

namespace App\Console\Commands;

use App\Services\Obligations\ObligationTracker;
use Illuminate\Console\Command;

class TrackObligations extends Command
{
    protected $signature = 'obligations:track';

    protected $description = 'Create expected project records for each period, mark met/missed, and notify responsible parties';

    public function handle(ObligationTracker $tracker): int
    {
        $s = $tracker->sync();
        $this->info("Expected entries created: {$s['created']} · met: {$s['met']} · missed: {$s['missed']} · people notified: {$s['notified']}");

        return self::SUCCESS;
    }
}
