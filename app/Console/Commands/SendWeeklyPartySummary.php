<?php

namespace App\Console\Commands;

use App\Mail\WeeklyPartySummaryMail;
use App\Models\CdeProject;
use App\Models\ProjectObligationItem;
use App\Models\ProjectParty;
use App\Services\HandOff\HandOffTracker;
use App\Support\RecordUrl;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

class SendWeeklyPartySummary extends Command
{
    protected $signature = 'obligations:weekly-summary {--project= : Limit to a single project ID}';

    protected $description = 'Send a weekly obligation & hand-off summary email to each project party lead.';

    public function handle(HandOffTracker $handOffTracker): int
    {
        $projectId = $this->option('project');
        $since = now()->subDays(7)->toDateString();

        $projects = CdeProject::withoutGlobalScopes()
            ->where('status', 'active')
            ->when($projectId, fn ($q) => $q->whereKey($projectId))
            ->get();

        $sent = 0;

        foreach ($projects as $project) {
            $parties = ProjectParty::withoutGlobalScopes()
                ->with('lead')
                ->where('cde_project_id', $project->id)
                ->get();

            if ($parties->isEmpty()) {
                continue;
            }

            $allHandOffs = $handOffTracker->openHandOffsForProject($project);
            $projectUrl = RecordUrl::module($project, 'data-health');

            foreach ($parties as $party) {
                $email = $party->leadEmail();
                if (! $email) {
                    continue;
                }

                $baseItems = ProjectObligationItem::withoutGlobalScopes()
                    ->where('cde_project_id', $project->id)
                    ->whereHas('obligation', fn ($q) => $q->withoutGlobalScopes()->where('project_party_id', $party->id));

                $stats = [
                    'met' => (clone $baseItems)->where('status', 'met')->where('due_date', '>=', $since)->count(),
                    'missed' => (clone $baseItems)->where('status', 'missed')->where('due_date', '>=', $since)->count(),
                    'due' => (clone $baseItems)->where('status', 'due')->count(),
                ];

                $partyHandOffs = $allHandOffs->where('party_id', $party->id)->values();

                if ($stats['met'] === 0 && $stats['missed'] === 0 && $stats['due'] === 0 && $partyHandOffs->isEmpty()) {
                    continue;
                }

                Mail::to($email)->send(new WeeklyPartySummaryMail(
                    project: $project,
                    party: $party,
                    obligationStats: $stats,
                    openHandOffs: $partyHandOffs,
                    projectUrl: $projectUrl,
                ));

                $sent++;
            }
        }

        $this->info("Weekly party summary sent to {$sent} party lead(s).");

        return self::SUCCESS;
    }
}
