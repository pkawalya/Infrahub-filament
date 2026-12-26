<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\ReadsEveryCompany;
use App\Models\Company;
use App\Models\SnagItem;
use App\Models\Task;
use App\Models\WorkOrder;
use App\Services\ModuleNotificationService;
use App\Support\RecordUrl;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class SendDeadlineReminders extends Command
{
    use ReadsEveryCompany;

    protected $signature = 'infrahub:deadline-reminders';

    protected $description = 'Send upcoming task/work-order deadline reminders and subscription limit warnings.';

    public function handle(ModuleNotificationService $notifications): int
    {
        // Two days ahead and on the day itself; one message per person.
        $days = [today()->toDateString(), today()->addDays(2)->toDateString()];
        $due = fn (string $class, array $finished) => $this->every($class)
            ->whereNotNull('assigned_to')->whereNotIn('status', $finished)
            ->where(fn ($q) => $q->whereDate('due_date', $days[0])->orWhereDate('due_date', $days[1]))->get();

        $items = collect()
            ->concat($due(Task::class, ['done', 'cancelled'])->map(fn ($r) => ['record' => $r, 'label' => "Task {$r->title}"]))
            ->concat($due(WorkOrder::class, ['completed', 'cancelled'])->map(fn ($r) => ['record' => $r, 'label' => "Work order {$r->wo_number} {$r->title}"]))
            ->concat($due(SnagItem::class, ['resolved', 'verified', 'closed'])->map(fn ($r) => ['record' => $r, 'label' => "Snag {$r->snag_number} {$r->title}"]));

        // Not to people who have left the company or the project since.
        $items = $items->filter(fn ($i) => $this->reachable((int) $i['record']->assigned_to, (int) $i['record']->company_id, (int) $i['record']->cde_project_id ?: null));
        $sent = 0;

        foreach ($items->groupBy(fn ($i) => $i['record']->assigned_to.'-'.$i['record']->company_id) as $mine) {
            $first = $mine->sortBy(fn ($i) => (string) $i['record']->due_date)->first()['record'];
            $user = $this->reachable((int) $first->assigned_to, (int) $first->company_id, (int) $first->cde_project_id ?: null);
            $lines = $mine->sortBy(fn ($i) => (string) $i['record']->due_date)
                ->map(fn ($i) => $i['label'].(\Carbon\Carbon::parse($i['record']->due_date)->isToday() ? ' is due today' : ' is due in 2 days'))->values()->all();

            $notifications->notify('due-soon', [$user], [
                'title' => count($lines) === 1 ? $lines[0] : count($lines).' items are due soon',
                'lines' => $lines,
            ], RecordUrl::for($first), $first->company_id, key: 'due-soon:'.$first->company_id, quietDays: 1);
            $sent++;
        }
        $this->line("  Due soon: {$items->count()} items, {$sent} people.");

        // ── Subscription limit warnings ───────────────────────────────
        $companies = Company::where('is_active', true)->get();

        foreach ($companies as $company) {
            try {
                $this->checkAndWarnLimits($company, $notifications);
            } catch (\Throwable $e) {
                Log::warning("Subscription limit check failed for company #{$company->id}: ".$e->getMessage());
            }
        }

        return self::SUCCESS;
    }

    private function checkAndWarnLimits(Company $company, ModuleNotificationService $notifications): void
    {
        $warnings = [];

        // Users limit
        $maxUsers = $company->getEffectiveMaxUsers();
        if ($maxUsers > 0) {
            $usedPct = round(($company->getCachedUserCount() / $maxUsers) * 100);
            if ($usedPct >= 90) {
                $warnings['users'] = "Team members: {$usedPct}% used ({$company->getCachedUserCount()}/{$maxUsers})";
            }
        }

        // Projects limit
        $maxProjects = $company->getEffectiveMaxProjects();
        if ($maxProjects > 0) {
            $usedPct = round(($company->getCachedProjectCount() / $maxProjects) * 100);
            if ($usedPct >= 90) {
                $warnings['projects'] = "Projects: {$usedPct}% used ({$company->getCachedProjectCount()}/{$maxProjects})";
            }
        }

        // Storage limit
        $maxStorage = $company->getEffectiveMaxStorageGb();
        if ($maxStorage > 0 && $company->current_storage_bytes > 0) {
            $usedPct = round(($company->current_storage_bytes / ($maxStorage * 1024 ** 3)) * 100);
            if ($usedPct >= 90) {
                $usedGb = round($company->current_storage_bytes / 1024 ** 3, 1);
                $warnings['storage'] = "Storage: {$usedPct}% used ({$usedGb}/{$maxStorage} GB)";
            }
        }

        // Trial expiry (≤7 days)
        if ($company->is_trial && $company->trial_ends_at?->isFuture()) {
            $days = (int) now()->diffInDays($company->trial_ends_at);
            if ($days <= 7) {
                $warnings['trial'] = "Trial expires in {$days} ".\Illuminate\Support\Str::plural('day', $days);
            }
        }

        // Subscription expiry (≤14 days)
        if ($company->subscription_expires_at && $company->billing_cycle !== 'unlimited') {
            if (! $company->subscription_expires_at->isFuture()) {
                $warnings['expired'] = "Subscription expired on {$company->subscription_expires_at->format('M j, Y')}";
            } elseif (now()->diffInDays($company->subscription_expires_at) <= 14) {
                $days = (int) now()->diffInDays($company->subscription_expires_at);
                $warnings['renews'] = "Subscription renews in {$days} ".\Illuminate\Support\Str::plural('day', $days);
            }
        }

        if (empty($warnings)) {
            return;
        }

        // Once a week, and at once when a new kind of warning is added.
        $notifications->notify('subscription-limit-warning', $notifications->companyAdmins($company->id), [
            'company' => $company->name, 'lines' => array_values($warnings),
        ], url('/app/settings/upgrade'), $company->id, key: "limit:{$company->id}:".implode(',', array_keys($warnings)), quietDays: 7);

        $this->line("  Limit warning for {$company->name}: ".implode('; ', $warnings));
    }
}
