<?php

namespace App\Console\Commands;

use App\Services\HandOff\HandOffTracker;
use Illuminate\Console\Command;

class EscalateHandOffs extends Command
{
    protected $signature = 'handoffs:escalate';

    protected $description = 'Escalate overdue hand-offs and approaching claim notice deadlines.';

    public function handle(HandOffTracker $tracker): int
    {
        $result = $tracker->escalateOverdue();

        $this->info("Hand-offs checked: {$result['warned']} claim deadline warning(s), {$result['escalated']} overdue escalation(s).");

        $this->info('Overdue document reviews reminded: '.app(\App\Services\Documents\DocumentReview::class)->remindOverdue().'.');
        $this->info('Overdue SHEQ sign-offs reminded: '.app(\App\Services\Sheq\SheqSignOff::class)->remindOverdue().'.');

        return self::SUCCESS;
    }
}
