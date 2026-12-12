<?php

namespace App\Console\Commands;

use App\Mail\ActionDigestMail;
use App\Models\CdeProject;
use App\Models\Setting;
use App\Models\User;
use App\Services\Collaboration\ActionNotifier;
use App\Services\HandOff\HandOffTracker;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Daily / weekly email to each person listing everything waiting on them,
 * across all their projects, with one-click respond links. Each person
 * chooses daily, weekly (default) or off under their profile.
 */
class SendActionDigest extends Command
{
    protected $signature = 'actions:digest {--period=daily : daily or weekly} {--user= : Only this user id}';

    protected $description = 'Email each person what is waiting on them (daily or weekly, by their preference).';

    public const FREQUENCIES = ['daily' => 'Daily (each weekday morning)', 'weekly' => 'Weekly (Monday morning)', 'off' => 'Off'];

    public function handle(HandOffTracker $tracker): int
    {
        $period = $this->option('period') === 'weekly' ? 'weekly' : 'daily';
        $sent = 0;

        $userIds = DB::table('cde_project_members')->distinct()->pluck('user_id');
        $users = User::withoutGlobalScopes()->whereIn('id', $userIds)->where('is_active', true)
            ->when($this->option('user'), fn ($q, $id) => $q->whereKey($id))->get();

        foreach ($users as $user) {
            $choice = (string) Setting::getUserValue('digest_frequency', 'weekly', $user->id);
            if ($choice !== $period || ! $user->email) {
                continue;
            }

            $projectIds = DB::table('cde_project_members')->where('user_id', $user->id)->pluck('cde_project_id');
            $blocks = [];
            $total = 0;
            $overdue = 0;

            foreach (CdeProject::withoutGlobalScopes()->whereIn('id', $projectIds)->whereIn('status', ['active', 'planning'])->orderBy('name')->get() as $project) {
                $items = $tracker->openHandOffsForProject($project, $user)
                    ->map(fn ($i) => $i + ['action_url' => match ($i['type']) {
                        'rfi' => in_array($i['status'], ['open', 'under_review'], true) ? ActionNotifier::actionUrl('rfi', $i['id'], $user->id) : null,
                        'submittal_review' => ActionNotifier::actionUrl('review', $i['id'], $user->id),
                        'transmittal' => ActionNotifier::actionUrl('transmittal', $i['id'], $user->id),
                        default => null,
                    }])->values()->all();

                if ($items) {
                    $blocks[] = ['project' => $project->name, 'items' => $items];
                    $total += count($items);
                    $overdue += collect($items)->where('is_overdue', true)->count();
                }
            }

            if (! $total) {
                continue;
            }

            Mail::to($user->email)->queue(new ActionDigestMail(
                recipientName: $user->name,
                period: $period,
                projects: $blocks,
                total: $total,
                overdue: $overdue,
                settingsUrl: url('/app/profile'),
            ));
            $sent++;
        }

        $this->info("Sent {$sent} {$period} digest(s).");

        return self::SUCCESS;
    }
}
