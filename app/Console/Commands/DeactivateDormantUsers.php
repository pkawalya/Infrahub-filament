<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class DeactivateDormantUsers extends Command
{
    protected $signature = 'users:deactivate-dormant
                            {--days=90 : Number of days of inactivity before deactivation}
                            {--pending-days=180 : Grace period for accounts that have never signed in}
                            {--dry-run : Show what would be deactivated without making changes}';

    protected $description = 'Deactivate users who have not logged in within the configured number of days.';

    public function handle(): int
    {
        $days = (int) $this->option('days');
        $isDry = $this->option('dry-run');

        $pendingDays = max($days, (int) $this->option('pending-days'));

        $query = User::where('is_active', true)
            ->whereNotIn('user_type', ['super_admin'])
            ->where(function ($q) use ($days, $pendingDays) {
                // Signed in before, but not for $days days.
                $q->where('last_login_at', '<', now()->subDays($days))
                    // Never signed in: a pending invitation. Give onboarding
                    // a longer grace period, but don't leave an unused
                    // account (whose credentials were emailed) active forever.
                    ->orWhere(fn ($q) => $q->whereNull('last_login_at')
                        ->where('created_at', '<', now()->subDays($pendingDays)));
            });

        $count = $query->count();

        if ($count === 0) {
            $this->info('No dormant users found.');

            return self::SUCCESS;
        }

        if ($isDry) {
            $this->warn("[DRY RUN] Would deactivate {$count} dormant user(s) (inactive for {$days}+ days):");
            $query->each(fn (User $u) => $this->line("  - {$u->email} (last login: ".($u->last_login_at?->toDateString() ?? 'never').')'));

            return self::SUCCESS;
        }

        $emails = $query->pluck('email')->toArray();
        $query->update(['is_active' => false]);

        Log::channel('security')->info('DORMANT_USERS_DEACTIVATED', [
            'count' => $count,
            'emails' => $emails,
            'days' => $days,
        ]);

        // Alert super admins
        try {
            $admins = User::where('user_type', 'super_admin')->where('is_active', true)->pluck('email')->toArray();
            if (! empty($admins)) {
                Mail::to($admins)->send((new \App\Mail\RecordNotificationMail("{$count} dormant user(s) deactivated", ["They had not signed in for more than {$days} days. You can activate them again from the admin Users page."], null, url('/admin/users')))
                    ->details([], 'Open users', ''));
            }
        } catch (\Throwable $e) {
            Log::error('Failed to send dormant-user alert: '.$e->getMessage());
        }

        $this->info("Deactivated {$count} dormant user(s) (inactive for {$days}+ days).");

        return self::SUCCESS;
    }
}
