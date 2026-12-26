<?php

namespace App\Console\Commands;

use App\Models\UserInvitation;
use App\Services\InvitationService;
use Illuminate\Console\Command;

/** Reminds invited people who have not joined, after 3 and after 10 days, and then leaves them alone. */
class RemindInvitations extends Command
{
    public const AFTER_DAYS = [3, 10];

    protected $signature = 'invitations:remind {--dry-run : Show who would be reminded}';

    protected $description = 'Remind people who were invited and have not joined yet (at most twice)';

    public function handle(InvitationService $invitations): int
    {
        $sent = 0;
        foreach (UserInvitation::withoutGlobalScopes()->valid()->where('reminders_sent', '<', count(self::AFTER_DAYS))->with('user')->get() as $invitation) {
            if ($invitation->created_at->gt(now()->subDays(self::AFTER_DAYS[$invitation->reminders_sent])) || ! $invitation->stillWanted()) {
                continue;
            }
            if ($this->option('dry-run') || $invitations->remind($invitation)) {
                $sent++;
            }
        }
        $this->info(($this->option('dry-run') ? 'Would remind ' : 'Reminded ')."{$sent} people.");

        return self::SUCCESS;
    }
}
