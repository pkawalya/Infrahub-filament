<?php

namespace App\Console\Commands;

use App\Models\CdeProject;
use App\Models\User;
use App\Services\Ai\AiClient;
use App\Services\Ai\AiUnavailable;
use App\Services\Ai\ProjectReportGenerator;
use App\Services\ModuleNotificationService;
use App\Support\RecordUrl;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Generates a weekly executive AI progress brief for each active project and sends it
 * to the project manager and company admins as an in-app/email notification.
 */
class SendWeeklyAiBrief extends Command
{
    protected $signature = 'ai:weekly-brief {--project= : Only run for one project ID} {--dry-run : Print briefs without sending notifications}';

    protected $description = 'Generate and send weekly AI executive progress briefs for active projects';

    public function handle(AiClient $client, ProjectReportGenerator $generator, ModuleNotificationService $notifications): int
    {
        if (! $client->isAvailable()) {
            $this->warn('AI is not configured (GEMINI_API_KEY missing). Skipping weekly briefs.');

            return self::SUCCESS;
        }

        $query = CdeProject::withoutGlobalScopes()->where('status', 'active');
        if ($id = $this->option('project')) {
            $query->whereKey((int) $id);
        }

        $sent = 0;
        foreach ($query->cursor() as $project) {
            $recipients = User::hasLevelIn($project->company_id, ['company_admin'])->where('is_active', true)->get();
            if ($project->manager_id && ($pm = User::withoutGlobalScopes()->where('is_active', true)->find($project->manager_id))) {
                $recipients->push($pm);
            }
            $recipients = $recipients->unique('id')->values();
            if ($recipients->isEmpty()) {
                continue;
            }

            try {
                $brief = $generator->generateProgressReport($recipients->first(), $project, 'weekly', 'internal');
            } catch (AiUnavailable $e) {
                Log::warning('Weekly AI brief skipped', ['project_id' => $project->id, 'error' => $e->getMessage()]);

                continue;
            }

            if ($this->option('dry-run')) {
                $this->line("=== {$project->name} ===");
                $this->line(Str::limit($brief['text'], 500));

                continue;
            }

            $notifications->notify(
                'ai-weekly-brief',
                $recipients->all(),
                [
                    'title' => "Weekly AI Brief — {$project->name}",
                    'body' => Str::limit(strip_tags($brief['text']), 1200),
                ],
                RecordUrl::for($project),
                $project->company_id,
            );
            $sent++;
        }

        $this->info("Weekly AI briefs sent: {$sent}");

        return self::SUCCESS;
    }
}
